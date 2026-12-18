<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Предоставляет участнику сведения о принятых документах и квитанции его собственных действий.
 */
final readonly class AgreementService
{
    /**
     * Связывает каталог редакций с журналом решений.
     *
     * @param LegalRepository     $repo    соединение и операции с данными в транзакции
     * @param DocumentCatalog     $catalog каталог редакций документов
     * @param AgreementRepository $events  журнал решений участника
     */
    public function __construct(private LegalRepository $repo, private DocumentCatalog $catalog, private AgreementRepository $events) {}

    /**
     * Сопоставляет действующие решения пользователя с текущим выпуском документов.
     *
     * @param Actor $actor участник с версией авторизации на момент входа
     *
     * @return array<string,mixed> выпуск, недостающие решения, состояние доступа и история
     */
    public function requirements(Actor $actor): array
    {
        return $this->repo->atomic(function () use ($actor) {
            $release = $this->catalog->current();
            $account = $this->repo->account($actor);
            $active = $this->events->active($account['subject_key']);
            $requiredKinds = array_keys($this->events->requiredFlags($release, $active));

            return compact('release', 'requiredKinds') + ['state' => $requiredKinds ? 'renewal_required' : 'active']
                + $this->history($account);
        });
    }

    /**
     * Возвращает квитанции участника без проверки текущего выпуска документов.
     *
     * @param Actor $actor участник с версией авторизации на момент входа
     *
     * @return array<string,mixed> решения и публикации участника
     */
    public function receipts(Actor $actor): array
    {
        return $this->repo->atomic(fn() => $this->history($this->repo->account($actor)));
    }

    /**
     * Выбирает решения и публикации по разным внутренним ключам аккаунта.
     *
     * @param array<string,mixed> $account данные учётной записи и профиля форума
     *
     * @return array<string,mixed> данные квитанций без внутренних ключей участника
     */
    private function history(array $account): array
    {
        $decisions = $this->repo->db->query(
            <<<'SQL'
                    SELECT e.id,e.kind,e.document_code,e.release_id,e.accepted_at,e.ended_at,e.end_reason,
                    LOWER(HEX(e.receipt_key)) receipt_key,LOWER(HEX(d.sha256)) sha256,
                    CONCAT('/legal/',d.code) url,r.rules_label,r.consent_label,r.privacy_code
                    FROM legal_agreement e JOIN legal_document d ON d.code=e.document_code
                    JOIN legal_release r ON r.id=e.release_id WHERE e.subject_key=:subject ORDER BY e.id
                SQL,
            ['subject' => $account['subject_key']],
        )->all();
        $publications = $this->repo->db->query(
            <<<'SQL'
                    SELECT p.id,p.previous_id,p.operation,p.topic_id,p.message_id,p.revision,p.format,
                    LOWER(HEX(p.digest)) digest,p.occurred_at,p.rules_code,p.release_id,p.accepted_at,
                    LOWER(HEX(p.acceptance_ref)) acceptance_ref,CONCAT('/legal/',p.rules_code) url,r.publish_label,LOWER(HEX(d.sha256)) rules_sha256,p.auth_method
                    FROM forum_publication_event p LEFT JOIN legal_release r ON r.id=p.release_id
                    LEFT JOIN legal_document d ON d.code=p.rules_code WHERE p.actor_key=:author ORDER BY p.id
                SQL,
            ['author' => $account['author_key']],
        )->all();

        return compact('decisions', 'publications');
    }

    /**
     * Заменяет только решения по документам, которые требуется принять заново.
     *
     * @param Actor               $actor участник с версией авторизации на момент входа
     * @param FormKey             $form  проверенный ключ формы
     * @param array<string,mixed> $flags переданные отметки принятия правил или согласия
     *
     * @return array<string,mixed> обновлённая история решений и публикаций
     */
    public function renew(Actor $actor, FormKey $form, array $flags): array
    {
        return $this->repo->decision($form, function () use ($actor, $form, $flags) {
            $release = $this->catalog->current();
            $form->require('renew:' . $actor->id, (string) $release['id']);
            $account = $this->repo->account($actor);
            $subject = $account['subject_key'];
            $active = $this->events->active($subject);
            $confirmed = $this->events->validate($release, $form, $flags, $active);
            $this->events->record($subject, $release, $form, $confirmed);

            return $this->history($account);
        });
    }
}
