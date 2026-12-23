<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Contract\Mail\TransportInterface;
use Vasoft\Joke\Forum\Auth\PasswordHasher;
use Vasoft\Joke\Mail\Address;
use Vasoft\Joke\Mail\Email;

/**
 * Управляет очередью регистрационных писем и активацией аккаунта по одноразовой ссылке.
 */
final readonly class DeliveryService
{
    /**
     * Задаёт адрес сайта и ограничения на отправку ссылок.
     *
     * @param LegalRepository $repo        соединение и операции с данными в транзакции
     * @param PasswordHasher  $hasher      сервис хеширования и проверки паролей
     * @param string          $origin      адрес сайта без пути, HTTP и порт допустимы только для localhost
     * @param int             $minutes     срок действия ссылки в минутах
     * @param int             $maxAttempts предельное число попыток отправки
     *
     * @throws \InvalidArgumentException неверный адрес сайта или неположительный лимит
     */
    public function __construct(
        private LegalRepository $repo,
        private PasswordHasher $hasher,
        private string $origin,
        private int $minutes,
        private int $maxAttempts,
    ) {
        $local = preg_match('~^https?://localhost(?::([1-9][0-9]{0,4}))?$~iD', $origin, $matches)
            && (int) ($matches[1] ?? 0) <= 65535;
        if ((!$local && !preg_match('~^https://[a-z0-9.-]+$~iD', $origin)) || $minutes < 1 || $maxAttempts < 1) {
            throw new \InvalidArgumentException();
        }
    }

    /**
     * Блокирует учётную запись в текущей транзакции и проверяет возможность активации.
     *
     * @param int $id идентификатор пользователя
     *
     * @return bool true для неподтверждённой записи без даты закрытия
     */
    private function pendingActivation(int $id): bool
    {
        $user = $this->repo->row('SELECT confirmed,closed_at FROM user WHERE id=:id FOR UPDATE', compact('id'));

        return !$user['confirmed'] && null === $user['closed_at'];
    }

    /**
     * Передаёт очередное письмо почтовому транспорту.
     *
     * @param TransportInterface $transport          почтовый транспорт
     * @param Address            $from               адрес отправителя
     * @param null|int           $registrationUserId идентификатор регистрации для немедленной отправки
     *
     * @return bool true, если письмо передано транспорту
     */
    public function sendNext(TransportInterface $transport, Address $from, ?int $registrationUserId = null): bool
    {
        return $this->deliver(static function (string $to, string $subject, #[\SensitiveParameter] string $body) use ($transport, $from): void {
            $transport->send(new Email($from, [new Address($to)], $subject, text: $body));
        }, $registrationUserId);
    }

    /**
     * Повторно ставит письмо активации в очередь после проверки адреса вызывающей стороной.
     *
     * @param int $id идентификатор пользователя
     *
     * @return bool разрешена ли повторная отправка
     */
    public function requeue(int $id): bool
    {
        return $this->repo->atomic(function () use ($id): bool {
            if (!$this->pendingActivation($id)) {
                return false;
            }
            $updated = $this->repo->db->execute(
                <<<'SQL'
                        UPDATE mail_queue q JOIN registration_delivery d ON d.user_id=q.user_id
                        SET q.state='queued',q.next_try_at=UTC_TIMESTAMP(6),d.token_digest=NULL,d.token_until=NULL
                        WHERE q.user_id=:id AND q.kind='registration' AND q.state='sent'
                        AND q.expires_at>UTC_TIMESTAMP(6) AND q.next_try_at<=UTC_TIMESTAMP(6) AND q.attempts<:max
                    SQL,
                compact('id') + ['max' => $this->maxAttempts],
            );

            return $updated > 0;
        });
    }

    /**
     * Обрабатывает одно готовое задание; транспорт вызывается вне транзакции.
     *
     * @param callable(string,string,string):void $send               обработчик отправки
     * @param null|int                            $registrationUserId идентификатор регистрации для немедленной отправки
     *
     * @return bool обработано ли задание
     *
     * @throws \RuntimeException ошибка транспорта
     */
    public function deliver(callable $send, ?int $registrationUserId = null): bool
    {
        $db = $this->repo->db;
        $db->execute('DELETE FROM mail_queue WHERE expires_at<=UTC_TIMESTAMP(6) ORDER BY expires_at LIMIT 100');
        $db->execute('DELETE FROM password_reset WHERE expires_at<=UTC_TIMESTAMP(6) ORDER BY expires_at LIMIT 100');
        $item = $db->query(
            <<<'SQL'
                    SELECT id,user_id FROM mail_queue
                    WHERE expires_at>UTC_TIMESTAMP(6) AND attempts<:max AND next_try_at<=UTC_TIMESTAMP(6)
                    AND (state='queued' OR (state='sending' AND reserved_until<=UTC_TIMESTAMP(6)))
                    AND (:registrationUserId IS NULL OR (user_id=:registrationUserIdMatch AND kind='registration'))
                    ORDER BY next_try_at,id LIMIT 1
                SQL,
            ['max' => $this->maxAttempts, 'registrationUserId' => $registrationUserId, 'registrationUserIdMatch' => $registrationUserId],
        )->fetch();
        if (!$item) {
            return false;
        }
        $id = (int) $item['id'];
        $userId = (int) $item['user_id'];
        $reservation = random_bytes(16);
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token, true);
        $claimed = $this->repo->atomic(function () use ($id, $userId, $reservation, $hash) {
            $user = $this->repo->db->query(
                <<<'SQL'
                        SELECT u.email,u.confirmed,u.closed_at,u.actor_kind,u.auth_version,
                               (u.blocked_to IS NULL OR u.blocked_to<NOW())
                               AND f.user_id IS NOT NULL AND (f.blocked_to IS NULL OR f.blocked_to<NOW()) AS unblocked
                        FROM user u LEFT JOIN forum_user f ON f.user_id=u.id WHERE u.id=:userId FOR UPDATE
                    SQL,
                compact('userId'),
            )->fetch();
            if (!$user) {
                return null;
            }
            $job = $this->repo->db->query('SELECT * FROM mail_queue WHERE id=:id FOR UPDATE', compact('id'))->fetch();
            if (!$job || !$this->repo->db->execute(
                <<<'SQL'
                        UPDATE mail_queue SET state='sending',reservation=:reservation,
                        reserved_until=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 5 MINUTE),attempts=attempts+1,
                        next_try_at=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 5 MINUTE)
                        WHERE id=:id AND expires_at>UTC_TIMESTAMP(6) AND attempts<:max
                        AND next_try_at<=UTC_TIMESTAMP(6)
                        AND (state='queued' OR (state='sending' AND reserved_until<=UTC_TIMESTAMP(6)))
                    SQL,
                compact('id', 'reservation') + ['max' => $this->maxAttempts],
            )) {
                return null;
            }
            $kind = $job['kind'];
            $valid = null === $user['closed_at'];
            if ('registration' === $kind) {
                $valid = $valid && !$user['confirmed'];
                $table = 'registration_delivery';
            } else {
                $valid = $valid && $user['confirmed'] && 'self' === $user['actor_kind'] && $user['unblocked']
                    && (int) $job['auth_version'] === (int) $user['auth_version'];
                $table = 'password_reset';
            }
            if ($valid && 'password_changed' !== $kind) {
                $valid = 1 === $this->repo->db->execute(
                    "UPDATE {$table} SET token_digest=:hash,token_until=LEAST(expires_at,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL :minutes MINUTE)) WHERE user_id=:userId AND expires_at>UTC_TIMESTAMP(6)"
                    . ('password_reset' === $kind ? ' AND auth_version=:version' : ''),
                    compact('hash', 'userId') + ['minutes' => $this->minutes]
                        + ('password_reset' === $kind ? ['version' => $job['auth_version']] : []),
                );
            }
            if (!$valid) {
                $this->repo->db->execute("UPDATE mail_queue SET state='sent',reservation=NULL,reserved_until=NULL WHERE id=:id AND reservation=:reservation", compact('id', 'reservation'));

                return null;
            }

            return ['kind' => $kind, 'email' => $user['email']];
        });
        if (!$claimed) {
            return true;
        }
        $kind = $claimed['kind'];
        $subject = match ($kind) {
            'registration' => 'Подтверждение регистрации',
            'password_reset' => 'Восстановление пароля',
            'password_changed' => 'Пароль изменён',
        };
        $body = match ($kind) {
            'registration' => "Чтобы задать пароль, откройте одноразовую ссылку в течение {$this->minutes} мин.\n"
                . $this->origin . '/user/activate#' . $token . "\nЕсли вы не регистрировались, проигнорируйте письмо.",
            'password_reset' => "Чтобы восстановить пароль, откройте одноразовую ссылку в течение {$this->minutes} мин.\n"
                . $this->origin . '/user/reset-password#' . $token . "\nЕсли вы не запрашивали восстановление, проигнорируйте письмо.",
            'password_changed' => 'Пароль вашей учётной записи изменён.',
        };

        try {
            $send($claimed['email'], $subject, $body);
        } catch (\Throwable) {
            $this->finishAttempt($id, $userId, $reservation, $kind, $hash, false);

            throw new \RuntimeException('delivery_failed');
        }
        $this->finishAttempt($id, $userId, $reservation, $kind, $hash, true);

        return true;
    }

    /**
     * Фиксирует результат только для действующего резервирования.
     *
     * @param int    $id          идентификатор задания
     * @param int    $userId      идентификатор участника
     * @param string $reservation идентификатор попытки
     * @param string $kind        вид письма
     * @param string $hash        хеш выданного кода
     * @param bool   $success     успешна ли отправка
     */
    private function finishAttempt(int $id, int $userId, string $reservation, string $kind, string $hash, bool $success): void
    {
        $this->repo->atomic(function () use ($id, $userId, $reservation, $kind, $hash, $success): void {
            if (!$this->repo->db->query('SELECT id FROM user WHERE id=:userId FOR UPDATE', compact('userId'))->fetch()) {
                return;
            }
            $state = $success ? 'sent' : 'queued';
            $changed = $this->repo->db->execute(
                <<<'SQL'
                        UPDATE mail_queue SET state=:state,reservation=NULL,reserved_until=NULL
                        WHERE id=:id AND user_id=:userId AND state='sending' AND reservation=:reservation
                        AND reserved_until>UTC_TIMESTAMP(6)
                    SQL,
                compact('id', 'userId', 'state', 'reservation'),
            );
            if ($changed && !$success && 'password_changed' !== $kind) {
                $table = 'registration' === $kind ? 'registration_delivery' : 'password_reset';
                $this->repo->db->execute("UPDATE {$table} SET token_digest=NULL,token_until=NULL WHERE user_id=:userId AND token_digest=:hash", compact('userId', 'hash'));
            }
        });
    }

    /**
     * Погашает действующую ссылку и устанавливает пароль неподтверждённого аккаунта в одной транзакции.
     *
     * @param string $token    одноразовый токен из ссылки активации
     * @param string $password новый пароль пользователя
     *
     * @throws \DomainException ссылка или параметры активации недействительны
     */
    public function activate(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || strlen($password) < 6 || strlen($password) > 1024 || trim($password) !== $password) {
            throw new \DomainException('invalid_activation');
        }
        $hash = hash('sha256', $token, true);
        $id = $this->repo->row('SELECT user_id FROM registration_delivery WHERE token_digest=:hash', compact('hash'))['user_id'];
        $passwordHash = $this->hasher->hash($password);
        $this->repo->atomic(function () use ($id, $hash, $passwordHash): void {
            if (!$this->pendingActivation($id)) {
                throw new \DomainException('invalid_activation');
            }
            $this->repo->write(
                <<<'SQL'
                        DELETE FROM registration_delivery WHERE user_id=:id AND token_digest=:hash
                        AND token_until>UTC_TIMESTAMP(6) AND expires_at>UTC_TIMESTAMP(6)
                    SQL,
                compact('id', 'hash'),
            );
            $this->repo->write('UPDATE user SET confirmed=1,password=:passwordHash WHERE id=:id AND confirmed=0 AND closed_at IS NULL', compact('id', 'passwordHash'));
        });
    }
}
