<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Forum\Auth\PasswordHasher;

/**
 * Закрывает учётные записи и прекращает действие принятых решений. Физическим удалением занимается RetentionService.
 */
final readonly class AccountLifecycle
{
    /**
     * Задаёт сроки очистки после закрытия и отзыва согласия.
     *
     * @param LegalRepository     $repo           соединение и операции с данными в транзакции
     * @param AgreementRepository $events         журнал решений участника
     * @param PasswordHasher      $hasher         сервис хеширования и проверки паролей
     * @param int                 $purgeDays      предельный срок очистки в днях с момента закрытия
     * @param int                 $withdrawalDays предельный срок в днях с момента получения отзыва
     *
     * @throws \InvalidArgumentException срок меньше одного дня
     */
    public function __construct(
        private LegalRepository $repo,
        private AgreementRepository $events,
        private PasswordHasher $hasher,
        private int $purgeDays,
        private int $withdrawalDays,
    ) {
        if (min($purgeDays, $withdrawalDays) < 1) {
            throw new \InvalidArgumentException();
        }
    }

    /**
     * Регистрирует отзыв согласия и закрывает аккаунт.
     *
     * @param Actor   $actor     участник с версией авторизации на момент входа
     * @param FormKey $form      проверенный ключ формы
     * @param string  $password  текущий пароль участника
     * @param bool    $confirmed явное подтверждение действия в кабинете
     */
    public function withdraw(Actor $actor, FormKey $form, #[\SensitiveParameter] string $password, bool $confirmed): void
    {
        $this->cabinet($actor, $form, $password, $confirmed, 'withdrawal');
    }

    /**
     * Закрывает аккаунт по запросу владельца без отдельного события отзыва.
     *
     * @param Actor   $actor     участник с версией авторизации на момент входа
     * @param FormKey $form      проверенный ключ формы
     * @param string  $password  текущий пароль участника
     * @param bool    $confirmed явное подтверждение действия в кабинете
     */
    public function close(Actor $actor, FormKey $form, #[\SensitiveParameter] string $password, bool $confirmed): void
    {
        $this->cabinet($actor, $form, $password, $confirmed, 'closure');
    }

    /**
     * Сверяет назначение формы, подтверждение и пароль перед закрытием из кабинета.
     *
     * @param Actor   $actor     участник с версией авторизации на момент входа
     * @param FormKey $form      проверенный ключ формы
     * @param string  $password  текущий пароль участника
     * @param bool    $confirmed явное подтверждение действия в кабинете
     * @param string  $reason    основание прекращения действия решений
     *
     * @throws \DomainException действие не подтверждено или пароль неверен
     */
    private function cabinet(Actor $actor, FormKey $form, #[\SensitiveParameter] string $password, bool $confirmed, string $reason): void
    {
        $form->require($reason . ':' . $actor->id);

        $this->repo->decision($form, function () use ($actor, $form, $password, $confirmed, $reason): void {
            $account = $this->repo->account($actor);
            if (!$confirmed || !$this->hasher->verify($password, $account['password'])) {
                throw new \DomainException('forbidden');
            }

            $this->finish($account, $reason, $form->key, 'cabinet');
        });
    }

    /**
     * Оформляет обращение из закрытого интерфейса оператора. Повторное обращение не меняет уже закрытый аккаунт.
     *
     * @param int                $id       идентификатор пользователя
     * @param string             $case     ключ дела оператора в виде 32 шестнадцатеричных символов
     * @param \DateTimeImmutable $received время получения обращения
     * @param bool               $withdraw признак отзыва согласия при закрытии
     *
     * @throws \DomainException неверный код дела или дата обращения в будущем
     */
    public function operator(int $id, string $case, \DateTimeImmutable $received, bool $withdraw): void
    {
        if (!preg_match('/^[0-9a-f]{32}$/D', $case) || $received > new \DateTimeImmutable()) {
            throw new \DomainException('invalid_case');
        }
        $stamp = $received->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');

        $this->repo->atomic(function () use ($id, $case, $stamp, $withdraw): void {
            $account = $this->repo->lockAccount($id);
            if (null === $account['closed_at']) {
                $reason = $withdraw ? 'withdrawal' : 'closure';
                $this->finish($account, $reason, bin2hex(random_bytes(16)), 'operator', $case, $stamp);
            }
        });
    }

    /**
     * Закрывает незавершённую регистрацию после истечения срока активации.
     *
     * @param int $id идентификатор пользователя
     *
     * @return bool true, если запись закрыта этим вызовом
     */
    public function expire(int $id): bool
    {
        return $this->repo->atomic(function () use ($id) {
            $account = $this->repo->lockAccount($id);
            if ($account['confirmed'] || null !== $account['closed_at'] || !$this->repo->db->query(
                <<<'SQL'
                        SELECT user_id FROM registration_delivery
                        WHERE user_id=:id AND expires_at<=UTC_TIMESTAMP(6) FOR UPDATE
                    SQL,
                compact('id'),
            )->fetch()) {
                return false;
            }
            $this->finish($account, 'expired', bin2hex(random_bytes(16)), 'expiry');

            return true;
        });
    }

    /**
     * Завершает действующие решения, отзывает доступ и назначает срок удаления.
     *
     * @param array<string,mixed> $account  данные учётной записи и профиля форума
     * @param string              $reason   о   снование прекращения действия решений
     * @param string              $key      ключ отправки в шестнадцатеричной записи
     * @param string              $channel  источник решения
     * @param ?string             $case     ключ дела оператора в виде 32 шестнадцатеричных символов
     * @param ?string             $received время обращения в UTC для расчёта срока удаления
     */
    private function finish(array $account, string $reason, string $key, string $channel, ?string $case = null, ?string $received = null): void
    {
        $id = $account['id'];
        $this->events->endAll($account['subject_key'], $reason, $key, $channel, $case);
        $days = $account['confirmed'] ? $this->purgeDays : 0;
        $this->repo->write(
            <<<'SQL'
                    UPDATE user SET confirmed=0,auth_version=auth_version+1,closed_at=UTC_TIMESTAMP(6),
                    purge_by=LEAST(DATE_ADD(UTC_TIMESTAMP(6),INTERVAL :days DAY),
                    DATE_ADD(COALESCE(:received,UTC_TIMESTAMP(6)),INTERVAL :deadline DAY)) WHERE id=:id AND closed_at IS NULL
                SQL,
            compact('id', 'days', 'received') + ['deadline' => $this->withdrawalDays],
        );
    }
}
