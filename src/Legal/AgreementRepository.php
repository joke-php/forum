<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Хранит каждое принятие документа вместе с данными о прекращении решения. Изменения выполняются в транзакции вызывающего сервиса.
 */
final readonly class AgreementRepository
{
    private const array FLAGS = ['rules' => 'accept_rules', 'consent' => 'grant_account'];

    /**
     * Задаёт срок хранения завершённых решений.
     *
     * @param LegalRepository $repo  соединение и операции с данными в транзакции
     * @param int             $years срок хранения в годах после прекращения действия решения
     *
     * @throws \InvalidArgumentException срок меньше одного года
     */
    public function __construct(private LegalRepository $repo, private int $years)
    {
        if ($years < 1) {
            throw new \InvalidArgumentException();
        }
    }

    /**
     * Читает действующие решения под разделяемой блокировкой и сверяет каждое со своим выпуском документов.
     * До вызова метода аккаунт участника должен быть заблокирован через FOR UPDATE в той же транзакции.
     *
     * @param string $subject двоичный ключ участника в журнале решений
     *
     * @return array<string,array<string,mixed>> решения по видам документов
     *
     * @throws \RuntimeException редакция документа не соответствует выпуску
     */
    public function active(string $subject): array
    {
        $rows = $this->repo->db->query(
            <<<'SQL'
                    SELECT a.id,a.kind,a.document_code,a.accepted_at,a.receipt_key,r.rules_code,r.consent_code
                    FROM legal_agreement a
                    JOIN legal_release r ON r.id=a.release_id
                    WHERE a.active_subject=:subject LOCK IN SHARE MODE
                SQL,
            compact('subject'),
        )->all();
        foreach ($rows as $row) {
            $kind = $row['kind'];
            if ($row['document_code'] !== $row[$kind . '_code']) {
                throw new \RuntimeException('invalid_agreement');
            }
        }

        return array_column($rows, null, 'kind');
    }

    /**
     * Определяет, какие редакции правил и согласия ещё нужно принять.
     *
     * @param array<string,mixed>               $release действующий выпуск документов
     * @param array<string,array<string,mixed>> $active  действующие решения по видам документов
     *
     * @return array<string,string> имена обязательных полей формы по видам документов
     */
    public function requiredFlags(array $release, array $active): array
    {
        return array_filter(
            self::FLAGS,
            static fn($kind) => ($active[$kind]['document_code'] ?? null) !== $release[$kind . '_code'],
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Проверяет уникальность отправки, состав полей и явное подтверждение каждого решения.
     *
     * @param array<string,mixed>               $release действующий выпуск документов
     * @param FormKey                           $form    проверенный ключ формы
     * @param array<string,mixed>               $flags   переданные отметки принятия правил или согласия
     * @param array<string,array<string,mixed>> $active  действующие решения, при регистрации список пуст
     *
     * @return array<string,null|int|string> для каждого подтверждённого вида решения идентификатор прежней записи или null
     *
     * @throws \DomainException ключ уже использован или набор подтверждений неверен
     */
    public function validate(array $release, FormKey $form, array $flags, array $active = []): array
    {
        if ($this->repo->db->query('SELECT id FROM legal_agreement WHERE request_key=UNHEX(:key) LIMIT 1', ['key' => $form->key])->fetch()) {
            throw new \DomainException('already_processed');
        }
        $required = $this->requiredFlags($release, $active);
        if (!$required || array_diff(array_keys($flags), $required)) {
            throw new \DomainException('invalid_decision');
        }
        $confirmed = [];
        foreach ($required as $kind => $flag) {
            if (!isset($flags[$flag])) {
                throw new \DomainException('decision_required');
            }
            if ('1' !== $flags[$flag]) {
                throw new \DomainException('invalid_decision');
            }
            $confirmed[$kind] = $active[$kind]['id'] ?? null;
        }

        return $confirmed;
    }

    /**
     * Записывает проверенные решения в транзакции регистрации или обновления.
     *
     * @param string                        $subject   двоичный ключ участника в журнале решений
     * @param array<string,mixed>           $release   действующий выпуск документов
     * @param FormKey                       $form      проверенный ключ формы
     * @param array<string,null|int|string> $confirmed виды решений и прежние идентификаторы из validate
     */
    public function record(string $subject, array $release, FormKey $form, array $confirmed): void
    {
        foreach ($confirmed as $kind => $previous) {
            if (null !== $previous) {
                $this->supersede($previous, $form->key);
            }
            $this->open($subject, $kind, $release, $form);
        }
    }

    /**
     * Записывает решение с ключом квитанции и делает его действующим.
     *
     * @param string              $subject двоичный ключ участника в журнале решений
     * @param string              $kind    вид решения, rules или consent
     * @param array<string,mixed> $release действующий выпуск документов
     * @param FormKey             $form    проверенный ключ формы
     */
    private function open(string $subject, string $kind, array $release, FormKey $form): void
    {
        $this->repo->write(
            <<<'SQL'
                    INSERT INTO legal_agreement
                    (subject_key,kind,document_code,release_id,accepted_at,channel,actor_kind,request_key,receipt_key)
                    VALUES(:subject,:kind,:code,:release,UTC_TIMESTAMP(6),:channel,'self',UNHEX(:key),:receipt)
                SQL,
            [
                'subject' => $subject, 'kind' => $kind,
                'code' => $release[$kind . '_code'], 'release' => $release['id'], 'key' => $form->key,
                'channel' => 'register' === $form->purpose ? 'register' : 'renewal', 'receipt' => random_bytes(16),
            ],
        );
    }

    /**
     * Завершает только заменяемое решение при принятии новой редакции.
     *
     * @param int|string $id  идентификатор действующего решения
     * @param string     $key ключ отправки в шестнадцатеричной записи
     */
    private function supersede(int|string $id, string $key): void
    {
        $this->repo->write(
            <<<'SQL'
                    UPDATE legal_agreement
                    SET ended_at = UTC_TIMESTAMP(6), end_reason = 'superseded', end_channel = 'renewal',
                        end_request_key = UNHEX(:key),
                        purge_at = DATE_ADD(UTC_TIMESTAMP(6), INTERVAL :years YEAR)
                    WHERE id = :id AND ended_at IS NULL
                SQL,
            compact('id', 'key') + ['years' => $this->years],
        );
    }

    /**
     * Завершает все действующие решения при закрытии заблокированного в транзакции аккаунта.
     *
     * @param string  $subject двоичный ключ участника в журнале решений
     * @param string  $reason  основание прекращения действия решений
     * @param string  $key     ключ отправки в шестнадцатеричной записи
     * @param string  $channel источник решения
     * @param ?string $case    ключ дела оператора в виде 32 шестнадцатеричных символов
     */
    public function endAll(string $subject, string $reason, string $key, string $channel, ?string $case = null): void
    {
        $params = compact('subject', 'channel', 'key', 'reason') + ['years' => $this->years];
        // Веб-процессу не требуется право изменять ключ дела оператора.
        $caseSql = '';
        if (null !== $case) {
            $caseSql = ', end_case_key = UNHEX(:case)';
            $params['case'] = $case;
        }
        $this->repo->db->execute(
            <<<SQL
                    UPDATE legal_agreement
                    SET ended_at = UTC_TIMESTAMP(6), end_reason = :reason, end_channel = :channel,
                        end_request_key = UNHEX(:key){$caseSql},
                        purge_at = DATE_ADD(UTC_TIMESTAMP(6), INTERVAL :years YEAR)
                    WHERE active_subject = :subject
                SQL,
            $params,
        );
    }
}
