<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Удаляет закрытые аккаунты и завершённые решения с учётом сроков и приостановки удаления.
 */
final readonly class RetentionService
{
    /**
     * Связывает очистку данных с закрытием просроченных регистраций.
     *
     * @param LegalRepository  $repo      соединение и операции с данными в транзакции
     * @param AccountLifecycle $lifecycle сервис закрытия учётных записей
     */
    public function __construct(private LegalRepository $repo, private AccountLifecycle $lifecycle) {}

    /**
     * Удаляет событие по отдельному решению о прекращении использования. Внешние ключи защищают редакции, на которые ещё есть ссылки.
     *
     * @param int $event идентификатор события в журнале публикаций
     */
    public function retirePublication(int $event): void
    {
        $this->repo->atomic(fn() => $this->repo->write('DELETE FROM forum_publication_event WHERE id=:event', ['event' => $event]));
    }

    /**
     * Обрабатывает аккаунты и завершённые решения отдельными порциями. До успешной внешней очистки профиль сохраняется для повтора.
     *
     * @param int                       $limit   размер порции для каждого вида заданий
     * @param callable(int,string):bool $cleanup повторяемая операция очистки по идентификатору и нику, возвращающая true после успеха
     *
     * @return array{processed:int,skipped:int,errors:int} число удалённых записей, пропущенных аккаунтов и ошибок (одна на аккаунт или порцию решений)
     *
     * @throws \InvalidArgumentException размер порции вне диапазона от 1 до 1000
     */
    public function run(int $limit, callable $cleanup): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new \InvalidArgumentException();
        }
        $counts = ['processed' => 0, 'skipped' => 0, 'errors' => 0];
        $db = $this->repo->db;
        $jobs = $db->query(
            <<<'SQL'
                    SELECT u.id, u.closed_at, f.nickname FROM user u
                    JOIN forum_user f ON f.user_id = u.id
                    LEFT JOIN registration_delivery d ON d.user_id = u.id
                    WHERE u.confirmed = 0 AND (u.closed_at IS NOT NULL OR d.expires_at <= UTC_TIMESTAMP(6))
                    ORDER BY COALESCE(u.purge_by, d.expires_at), u.id
                    LIMIT :limit
                SQL,
            compact('limit'),
        )->all();
        foreach ($jobs as $job) {
            try {
                $id = (int) $job['id'];
                $closed = null !== $job['closed_at'] || $this->lifecycle->expire($id);
                if (!$closed || true !== $cleanup($id, $job['nickname'])) {
                    ++$counts['skipped'];

                    continue;
                }
                $this->repo->write('DELETE FROM user WHERE id=:id AND confirmed=0 AND closed_at IS NOT NULL', compact('id'));
                ++$counts['processed'];
            } catch (\Throwable) {
                ++$counts['errors'];
            }
        }

        try {
            $counts['processed'] += $db->execute(
                <<<'SQL'
                        DELETE FROM legal_agreement
                        WHERE purge_at <= UTC_TIMESTAMP(6) AND hold_case_key IS NULL
                        ORDER BY purge_at, id
                        LIMIT :limit
                    SQL,
                compact('limit'),
            );
        } catch (\Throwable) {
            ++$counts['errors'];
        }

        return $counts;
    }
}
