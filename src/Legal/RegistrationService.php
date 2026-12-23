<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Forum\Auth\PasswordHasher;

/**
 * Регистрирует пользователя и профиль форума вместе с решениями по документам и заданием на отправку письма.
 */
final readonly class RegistrationService
{
    /**
     * Задаёт срок, отведённый пользователю на завершение регистрации.
     *
     * @param LegalRepository     $repo                соединение и операции с данными в транзакции
     * @param DocumentCatalog     $catalog             каталог редакций документов
     * @param AgreementRepository $events              журнал решений участника
     * @param PasswordHasher      $hasher              сервис хеширования и проверки паролей
     * @param int                 $pendingHours        срок завершения регистрации в часах
     * @param MailQueue           $mailQueue           общая очередь писем
     * @param null|\Closure       $deliverRegistration немедленная попытка отправки после регистрации
     *
     * @throws \InvalidArgumentException срок регистрации меньше часа
     */
    public function __construct(
        private LegalRepository $repo,
        private DocumentCatalog $catalog,
        private AgreementRepository $events,
        private PasswordHasher $hasher,
        private int $pendingHours,
        private MailQueue $mailQueue,
        private ?\Closure $deliverRegistration = null,
    ) {
        if ($pendingHours < 1) {
            throw new \InvalidArgumentException();
        }
    }

    /**
     * Проверяет профиль, выпуск и оба подтверждения до создания учётной записи в транзакции.
     *
     * @param string              $email    адрес для отправки ссылки активации
     * @param string              $nickname псевдоним участника
     * @param FormKey             $form     проверенный ключ формы
     * @param array<string,mixed> $flags    переданные отметки принятия правил или согласия
     *
     * @return int идентификатор пользователя, ожидающего активации
     *
     * @throws \DomainException неверные данные профиля, формы или решений
     */
    public function register(string $email, string $nickname, FormKey $form, array $flags): int
    {
        $email = trim($email);
        $nickname = trim($nickname);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || '' === $nickname
            || mb_strlen($nickname) > 255 || 0 !== preg_match('/[\p{C}<>]/u', $nickname)) {
            throw new \DomainException('invalid_profile');
        }

        $id = $this->repo->decision($form, function () use ($email, $nickname, $form, $flags) {
            $release = $this->catalog->current();
            $form->require('register', (string) $release['id']);
            $confirmed = $this->events->validate($release, $form, $flags);
            $subject = random_bytes(16);
            $id = $this->repo->insert(
                'INSERT INTO user(email,password,subject_key) VALUES(:email,:hash,:subject)',
                compact('email', 'subject') + ['hash' => $this->hasher->hash(bin2hex(random_bytes(32)))],
            );
            $this->repo->write(
                'INSERT INTO forum_user(user_id,nickname,author_key) VALUES(:id,:nickname,:author)',
                compact('id', 'nickname') + ['author' => random_bytes(16)],
            );
            $this->repo->write("INSERT INTO user_role SELECT :id,id FROM role WHERE module='forum' AND name='user'", compact('id'));
            $this->events->record($subject, $release, $form, $confirmed);
            $this->repo->write(
                <<<'SQL'
                        INSERT INTO registration_delivery(user_id,expires_at)
                        VALUES(:id,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL :hours HOUR))
                    SQL,
                compact('id') + ['hours' => $this->pendingHours],
            );
            $delivery = $this->repo->row('SELECT expires_at FROM registration_delivery WHERE user_id=:id', compact('id'));
            $this->mailQueue->enqueue('registration', $id, 'registration:' . $id, $delivery['expires_at']);

            return $id;
        });
        if (null !== $this->deliverRegistration) {
            try {
                ($this->deliverRegistration)($id);
            } catch (\Throwable) {
                // Регистрация сохранена, очередь повторит отправку.
            }
        }

        return $id;
    }
}
