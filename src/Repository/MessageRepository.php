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
        return $user->authorized && !$user->data->getBool('restricted', true) ? $this->connection->query(
            <<<'SQL'
                SELECT m.id, m.user_id, m.content, m.current_event_id, m.created_at,
                       CASE
                        WHEN t.last_read IS NULL THEN 1
                        WHEN t.last_read < m.created_at THEN 1
                        ELSE 0
                        END as is_unread
                FROM v_forum_public_messages m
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
                    SELECT m.id, m.user_id, m.content, m.current_event_id, m.created_at, 0 as is_unread
                    FROM v_forum_public_messages m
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
                FROM v_forum_public_messages
                WHERE id = :message_id
                SQL,
            [
                'message_id' => $messageId,
            ],
        );

        return false !== $result->fetch();
    }

    public function deleteMessage(int $id): bool
    {
        $result = $this->connection->execute(
            <<<'SQL'
                DELETE FROM forum_messages WHERE id = :message_id
                SQL,
            ['message_id' => $id],
        );

        return $result > 0;
    }
}
