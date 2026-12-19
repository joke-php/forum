<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Хранит неизменяемые редакции правил, согласия и политики, объединённые в выпуски.
 */
final readonly class DocumentCatalog
{
    private const array KINDS = ['rules', 'consent', 'privacy'];

    /**
     * Подключает хранилище редакций документов.
     *
     * @param LegalRepository $repo соединение и операции с данными в транзакции
     */
    public function __construct(private LegalRepository $repo) {}

    /**
     * Проверяет формат кода перед поиском редакции.
     *
     * @param string $code код редакции документа
     *
     * @throws \DomainException неверный формат кода
     */
    private function validateCode(string $code): void
    {
        if (!preg_match('/^(rules|consent|privacy)-[a-z0-9._-]{1,55}$/D', $code)) {
            throw new \DomainException('unavailable');
        }
    }

    /**
     * Получает архивную редакцию и сверяет её содержимое с сохранённой контрольной суммой.
     *
     * @param string $code код редакции документа
     *
     * @return array<string,mixed> документ с адресом и SHA-256 в шестнадцатеричной записи
     *
     * @throws \DomainException  код неверен или редакция отсутствует
     * @throws \RuntimeException содержимое архива повреждено
     */
    public function byCode(string $code): array
    {
        $this->validateCode($code);
        $doc = $this->repo->row('SELECT * FROM legal_document WHERE code=:code', compact('code'));
        if (!hash_equals($doc['sha256'], hash('sha256', $doc['body'], true))) {
            throw new \RuntimeException('archive_corrupt');
        }
        $doc['sha256'] = bin2hex($doc['sha256']);
        $doc['url'] = '/legal/' . $code;

        return $doc;
    }

    /**
     * Возвращает опубликованные редакции и периоды их действия.
     *
     * @param string $kind вид документа
     *
     * @return list<array{kind:string,code:string,title:string,url:string,current:bool,periods:list<array{starts_at:string,ends_at:?string}>}> редакции и периоды UTC
     *
     * @throws \DomainException неверный вид документа
     */
    public function versions(string $kind): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \DomainException('unavailable');
        }
        $rows = $this->repo->db->query(
            <<<'SQL'
                    SELECT d.kind, d.code, d.title, r.starts_at, r.ends_at, r.is_current
                    FROM legal_release r
                    JOIN legal_document d ON d.kind = :kind AND (
                        (d.kind = 'rules' AND d.code = r.rules_code)
                        OR (d.kind = 'consent' AND d.code = r.consent_code)
                        OR (d.kind = 'privacy' AND d.code = r.privacy_code)
                    )
                    ORDER BY r.starts_at
                SQL,
            compact('kind'),
        )->all();
        $versions = [];
        foreach ($rows as $row) {
            $code = $row['code'];
            if (!isset($versions[$code])) {
                $versions[$code] = [
                    'kind' => $row['kind'], 'code' => $code, 'title' => $row['title'],
                    'url' => '/legal/' . $code, 'current' => false, 'periods' => [],
                ];
            }
            $periods = &$versions[$code]['periods'];
            $last = count($periods) - 1;
            if ($last >= 0 && null !== $periods[$last]['ends_at'] && $periods[$last]['ends_at'] === $row['starts_at']) {
                $periods[$last]['ends_at'] = $row['ends_at'];
            } else {
                $periods[] = ['starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at']];
            }
            unset($periods);
            $versions[$code]['current'] = $versions[$code]['current'] || (bool) $row['is_current'];
            $versions[$code]['latest'] = $row['starts_at'];
        }
        usort($versions, static fn(array $a, array $b): int => strcmp($b['latest'], $a['latest']));
        foreach ($versions as &$version) {
            unset($version['latest']);
        }

        return $versions;
    }

    /**
     * Находит все выпуски, в которые входила редакция.
     *
     * @param string $code код редакции документа
     *
     * @return list<array<string,mixed>> периоды действия и подписи полей в порядке публикации
     *
     * @throws \DomainException код неверен или редакция отсутствует
     */
    public function intervals(string $code): array
    {
        $this->validateCode($code);
        $intervals = $this->repo->db->query(
            <<<'SQL'
                    SELECT id,starts_at,ends_at,rules_code,consent_code,privacy_code,
                    rules_label,consent_label,publish_label FROM legal_release
                    WHERE :code IN (rules_code,consent_code,privacy_code) ORDER BY starts_at
                SQL,
            compact('code'),
        )->all();
        if (!$intervals) {
            // Отличаем неизвестную редакцию от документа, ещё не включённого в выпуск.
            $this->repo->row('SELECT code FROM legal_document WHERE code=:code', compact('code'));
        }

        return $intervals;
    }

    /**
     * Читает реквизиты действующего выпуска под разделяемой блокировкой до конца транзакции.
     *
     * @return array<string,mixed> выпуск с кодами, заголовками и ссылками на редакции без текстов
     *
     * @throws \RuntimeException выпуск недоступен или архив повреждён
     */
    public function current(): array
    {
        if (0 === $this->repo->db->transactionLevel) {
            return $this->repo->atomic(fn() => $this->current());
        }
        $release = $this->repo->db->query(
            <<<'SQL'
                    SELECT r.id, r.rules_code, r.consent_code, r.privacy_code,
                           r.rules_label, r.consent_label, r.publish_label, r.starts_at, r.ends_at,
                           rules.title AS rules_title, consent.title AS consent_title, privacy.title AS privacy_title
                    FROM legal_release r
                    LEFT JOIN legal_document rules ON rules.code=r.rules_code AND rules.kind='rules'
                    LEFT JOIN legal_document consent ON consent.code=r.consent_code AND consent.kind='consent'
                    LEFT JOIN legal_document privacy ON privacy.code=r.privacy_code AND privacy.kind='privacy'
                    WHERE r.is_current = 1
                    LOCK IN SHARE MODE
                SQL,
        )->fetch();
        if (!$release) {
            throw new \RuntimeException('archive_unavailable');
        }
        foreach (self::KINDS as $kind) {
            $code = $release[$kind . '_code'];
            $this->validateCode($code);
            $title = $release[$kind . '_title'];
            if (null === $title) {
                throw new \RuntimeException('archive_corrupt');
            }
            $release[$kind] = ['code' => $code, 'kind' => $kind, 'title' => $title, 'url' => '/legal/' . $code];
            unset($release[$kind . '_title']);
        }

        return $release;
    }

    /**
     * Переключает выпуск в закрытом импортёре. Утверждённые хеши берутся из независимого манифеста.
     *
     * @param array<string,array{code:string,title:string,body:string,sha256:string,approved?:bool}> $documents утверждённые редакции по видам документов
     * @param array<string,string>                                                                   $labels    подписи полей принятия правил, согласия и публикации
     *
     * @return int идентификатор нового выпуска
     *
     * @throws \DomainException редакция или подпись поля не прошла проверку
     */
    public function activate(array $documents, array $labels): int
    {
        return $this->repo->atomic(function () use ($documents, $labels) {
            $previous = $this->repo->db->query(
                <<<'SQL'
                        SELECT id, rules_code, consent_code, privacy_code
                        FROM legal_release
                        WHERE is_current = 1
                        FOR UPDATE
                    SQL,
            )->fetch();
            $params = [];
            foreach (self::KINDS as $kind) {
                $doc = $documents[$kind];
                $code = $doc['code'];
                $title = $doc['title'];
                $body = $doc['body'];
                if (($doc['approved'] ?? false) !== true || !preg_match('/^' . $kind . '-[a-z0-9._-]{1,55}$/D', $code)
                    || '' === trim($title) || mb_strlen($title) > 255 || '' === trim($body) || !mb_check_encoding([$title, $body], 'UTF-8')
                    || preg_match('/проект редакции|ещ[её] не действует|черновик|draft/iu', $body)
                    || !hash_equals(hash('sha256', $body), $doc['sha256'])) {
                    throw new \DomainException('invalid_document');
                }
                if (!$this->repo->db->query('SELECT code FROM legal_document WHERE code=:code', compact('code'))->fetch()) {
                    $this->repo->write(
                        'INSERT INTO legal_document VALUES(:code,:kind,:title,:body,:hash,UTC_TIMESTAMP(6))',
                        compact('code', 'kind', 'title', 'body') + ['hash' => hash('sha256', $body, true)],
                    );
                } elseif (($previous[$kind . '_code'] ?? null) !== $code) {
                    throw new \DomainException('retired_code');
                }
                $stored = $this->byCode($code);
                if ($stored['body'] !== $body || $stored['title'] !== $title || $stored['kind'] !== $kind) {
                    throw new \DomainException('immutable_document');
                }
                $params[$kind] = $code;
            }
            foreach (['rules_label', 'consent_label', 'publish_label'] as $name) {
                $label = $labels[$name] ?? '';
                if ('' === trim($label) || mb_strlen($label) > 512 || !mb_check_encoding($label, 'UTF-8')) {
                    throw new \DomainException('invalid_label');
                }
                $params[$name] = $label;
            }
            $at = $this->repo->row('SELECT UTC_TIMESTAMP(6) AS stamp')['stamp'];
            if ($previous) {
                $old = $previous['id'];
                $this->repo->write('UPDATE legal_release SET ends_at=:at WHERE id=:old AND ends_at IS NULL', compact('at', 'old'));
            }

            return $this->repo->insert(
                <<<'SQL'
                        INSERT INTO legal_release
                        (rules_code,consent_code,privacy_code,rules_label,consent_label,publish_label,starts_at)
                        VALUES(:rules,:consent,:privacy,:rules_label,:consent_label,:publish_label,:at)
                    SQL,
                $params + compact('at'),
            );
        });
    }
}
