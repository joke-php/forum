<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Repository;

use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Db\Sql\Contract\ConnectionInterface;
use Vasoft\Joke\Db\Sql\Exceptions\QueryException;
use Vasoft\Joke\Forum\Legal\Actor;
use Vasoft\Joke\Forum\Legal\LegalRepository;

class TopicRepository
{
    private ConnectionInterface $connection;

    public function __construct(ConnectionManager $manager)
    {
        $this->connection = $manager->connection();
    }

    /**
     * @throws QueryException
     *
     * @todo брать информацию из поля?
     */
    public function getCount(?int $sectionId): int
    {
        if (null === $sectionId) {
            $result = $this->connection->query(
                'SELECT count(id) AS cnt FROM v_forum_public_topic;',
            );
        } else {
            $result = $this->connection->query(
                <<<'SQL'
                    WITH RECURSIVE section_tree AS (
                        SELECT id FROM forum_section WHERE id = :section_id

                        UNION ALL

                        SELECT fs.id
                        FROM forum_section fs
                        INNER JOIN section_tree st ON fs.parent_id = st.id
                        )
                    SELECT
                        count(t.id) AS cnt
                    FROM v_forum_public_topic t
                    WHERE t.section_id IN (SELECT id FROM section_tree);
                    SQL,
                ['section_id' => $sectionId],
            );
        }

        return (int) $result->fetch()['cnt'];
    }

    public function getPage(?int $sectionId, int $offset, int $limit, ?int $userId): array
    {
        if (null === $sectionId) {
            $result = $this->connection->query(
                <<<'SQL'
                    SELECT
                        t.id,
                        t.name,t.current_event_id,
                        t.user_id,
                        t.created_at,
                        t.updated_at,
                        t.messages,
                        t.section_id,
                        t.priority
                    FROM v_forum_public_topic t
                    ORDER BY t.priority, t.updated_at DESC
                    LIMIT :offset, :limit;
                    SQL,
                ['offset' => $offset, 'limit' => $limit],
            );
        } else {
            $result = $this->connection->query(
                <<<'SQL'
                    WITH RECURSIVE section_tree AS (
                        SELECT id FROM forum_section WHERE id = :section_id

                        UNION ALL

                        SELECT fs.id
                        FROM forum_section fs
                        INNER JOIN section_tree st ON fs.parent_id = st.id
                        )
                    SELECT
                        t.id,
                        t.name,t.current_event_id,
                        t.user_id,
                        t.created_at,
                        t.updated_at,
                        t.messages,
                        t.section_id,
                        t.priority
                    FROM v_forum_public_topic t
                    WHERE t.section_id IN (SELECT id FROM section_tree)
                    ORDER BY t.priority, t.updated_at DESC
                    LIMIT :offset, :limit;
                    SQL,
                ['section_id' => $sectionId, 'offset' => $offset, 'limit' => $limit],
            );
        }
        $topics = $result->all();

        if (empty($topics)) {
            return [];
        }
        if (null !== $userId) {
            $topicIds = array_column($topics, 'id');
            $unreadStatuses = $this->getUnreadStatuses($topicIds, $userId);
        }

        foreach ($topics as &$topic) {
            $topic['isUnread'] = (null !== $userId) ? ($unreadStatuses[$topic['id']] ?? true) : false;
        }

        return $topics;
    }

    public function markRead(int $topicId, Actor $actor, \DateTime $time): void
    {
        (new LegalRepository($this->connection))->eligible($actor, fn() => $this->connection->execute(
            <<<'SQL'
                    INSERT INTO forum_read_tracker(user_id,topic_id,last_read)
                    SELECT :user_id,id,:stamp FROM v_forum_public_topic WHERE id=:topic
                    ON DUPLICATE KEY UPDATE last_read=GREATEST(last_read,VALUES(last_read))
                SQL,
            ['user_id' => $actor->id, 'topic' => $topicId, 'stamp' => $time->format('Y-m-d H:i:s')],
        ));
    }

    private function getUnreadStatuses(array $topicIds, int $userId): array
    {
        if (empty($topicIds)) {
            return [];
        }
        $topicIds = array_map('intval', $topicIds);
        $ids = implode(',', $topicIds);

        $result = $this->connection->query(
            <<<SQL
                SELECT
                    t.id as topic_id,
                    CASE
                        WHEN rt.last_read IS NULL THEN 1
                        WHEN rt.last_read < t.updated_at THEN 1
                        ELSE 0
                    END as is_unread
                FROM v_forum_public_topic t
                LEFT JOIN forum_read_tracker rt
                    ON rt.user_id = :user_id AND rt.topic_id = t.id
                WHERE t.id IN ({$ids})
                SQL,
            ['user_id' => $userId],
        );

        $statuses = [];
        foreach ($result as $row) {
            $statuses[$row['topic_id']] = (bool) $row['is_unread'];
        }

        return $statuses;
    }

    public function getTopicInfo(int $sectionId, int $topicId): array|false
    {
        // @todo: Временное решение продумать механизм
        $result = $sectionId < 0
            ? $this->connection->query(
                <<<'SQL'
                    SELECT
                        t.id,
                        t.name,t.current_event_id,
                        t.user_id,
                        t.messages
                    FROM v_forum_public_topic t
                    WHERE t.id = :topic_id
                    ORDER BY t.priority, t.updated_at DESC;
                    SQL,
                ['topic_id' => $topicId],
            )
            : $this->connection->query(
                <<<'SQL'
                    SELECT
                        t.id,
                        t.name,t.current_event_id,
                        t.user_id,
                        t.messages
                    FROM v_forum_public_topic t
                    WHERE t.id = :topic_id AND t.section_id = :section_id
                    ORDER BY t.priority, t.updated_at DESC;
                    SQL,
                ['topic_id' => $topicId, 'section_id' => $sectionId],
            );

        return $result->fetch();
    }

    public function exists(int $topicId): bool
    {
        $result = $this->connection->query(
            <<<'SQL'
                SELECT id
                FROM v_forum_public_topic
                WHERE id = :topic_id
                SQL,
            [
                'topic_id' => $topicId,
            ],
        );

        return false !== $result->fetch();
    }

    public function delete(int $id): bool
    {
        $result = $this->connection->execute(
            <<<'SQL'
                DELETE FROM forum_topic WHERE id = :id
                SQL,
            ['id' => $id],
        );

        return $result > 0;
    }
}
