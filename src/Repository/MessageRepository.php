<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Repository;

use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Db\Sql\Contract\ConnectionInterface;

class MessageRepository
{
    private ConnectionInterface $connection;

    public function __construct(ConnectionManager $manager)
    {
        $this->connection = $manager->connection();
    }

    public function getMessages(?int $topicId, int $offset, int $limit, UserInterface $user): array
    {
        return $user->authorized ? $this->connection->query(
            <<<'SQL'
                SELECT m.id, m.user_id, m.content, m.admin_note, m.created_at,
                       CASE
                        WHEN t.last_read IS NULL THEN 1
                        WHEN t.last_read < m.created_at THEN 1
                        ELSE 0
                        END as is_unread
                FROM forum_messages m
                LEFT JOIN forum_read_tracker t ON m.topic_id = t.topic_id AND t.user_id = :user_id
                WHERE m.topic_id = :topic_id
                ORDER BY m.created_at
                LIMIT :limit
                OFFSET :offset
                SQL,
            [
                'user_id' => $user->id,
                'topic_id' => $topicId,
                'limit' => $limit,
                'offset' => $offset,
            ],
        )->all()
            : $this->connection->query(
                <<<'SQL'
                    SELECT m.id, m.user_id, m.content, m.admin_note, m.created_at, 0 as is_unread
                    FROM forum_messages m
                    WHERE m.topic_id = :topic_id
                    ORDER BY m.created_at
                    LIMIT :limit
                    OFFSET :offset
                    SQL,
                [
                    'topic_id' => $topicId,
                    'limit' => $limit,
                    'offset' => $offset,
                ],
            )->all();
    }

    public function exists(int $messageId): bool
    {
        $result = $this->connection->query(
            <<<'SQL'
                SELECT id
                FROM forum_messages
                WHERE id = :message_id
                SQL,
            [
                'message_id' => $messageId,
            ],
        );

        return false !== $result->fetch();
    }

    public function addMessage(int $userId, int $topicId, string $message): int
    {
        $this->connection->execute(
            'INSERT INTO forum_messages (topic_id, user_id, content) VALUES(:topic_id, :user_id, :content)',
            [
                'topic_id' => $topicId,
                'user_id' => $userId,
                'content' => $message,
            ],
        );

        return (int) $this->connection->getLastInsertId();
    }

    public function updateMessage(int $messageId, array $data): bool
    {
        $fields = [];
        foreach ($data as $key => $value) {
            $fields[] = "{$key} = :{$key}";
        }
        $fields = implode(', ', $fields);
        $data['message_id'] = $messageId;
        $result = $this->connection->execute(
            <<< SQL
                UPDATE forum_messages SET {$fields} WHERE id = :message_id
                SQL,
            $data,
        );

        return $result > 0;
    }

    public function deleteMessage(int $id): bool
    {
        $result = $this->connection->execute(
            <<< 'SQL'
                DELETE FROM forum_messages WHERE id = :message_id
                SQL,
            ['message_id' => $id],
        );

        return $result > 0;
    }
}
