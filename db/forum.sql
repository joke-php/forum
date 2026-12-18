CREATE TABLE forum_publication_event (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_key BINARY(16) NOT NULL UNIQUE,
    operation ENUM('topic_create','reply_create','title_edit','body_edit','moderation') NOT NULL,
    topic_id INT NOT NULL, message_id INT, revision INT UNSIGNED NOT NULL,
    previous_id BIGINT UNSIGNED REFERENCES forum_publication_event(id),
    digest BINARY(32) NOT NULL, format CHAR(2) NOT NULL,
    occurred_at DATETIME(6) NOT NULL, actor_key BINARY(16) NOT NULL,
    actor_kind ENUM('self','representative','moderator') NOT NULL, case_key BINARY(16),
    rules_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin REFERENCES legal_document(code),
    release_id BIGINT UNSIGNED REFERENCES legal_release(id),
    accepted_at DATETIME(6), acceptance_ref BINARY(16), auth_method VARCHAR(32) NOT NULL,
    INDEX(topic_id,message_id,revision), INDEX(actor_key,occurred_at)
) ENGINE=InnoDB;

CREATE TABLE forum_publication_hold (
    event_id BIGINT UNSIGNED PRIMARY KEY REFERENCES forum_publication_event(id),
    case_key BINARY(16) NOT NULL, review_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE forum_visibility_event (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope ENUM('signature','topic','message') NOT NULL, object_id BIGINT UNSIGNED NOT NULL,
    approved BOOLEAN NOT NULL, case_key BINARY(16) NOT NULL, occurred_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS forum_user
(
    author_key BINARY(16) NOT NULL UNIQUE,
    signature_hidden BOOLEAN NOT NULL DEFAULT 0,
    user_id    INT UNSIGNED PRIMARY KEY,
    nickname   VARCHAR(255) NOT NULL UNIQUE,
    blocked_to DATETIME     NULL,
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_section
(
    id          INT PRIMARY KEY AUTO_INCREMENT,
    name        VARCHAR(255) NOT NULL,
    slug        VARCHAR(255) NOT NULL UNIQUE,
    parent_id   INT          NULL,
    sort        INT DEFAULT 500,
    description TEXT,
    FOREIGN KEY (parent_id) REFERENCES forum_section (id) ON DELETE RESTRICT,
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_topic
(
    hidden BOOLEAN NOT NULL DEFAULT 0,
    current_event_id BIGINT UNSIGNED REFERENCES forum_publication_event(id),
    id         INT PRIMARY KEY AUTO_INCREMENT,
    name       VARCHAR(255)       NOT NULL,
    section_id INT                NOT NULL,
    user_id    INT UNSIGNED,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    messages   INT      DEFAULT 0 NOT NULL,
    priority   INT      DEFAULT 500,
    UNIQUE KEY unique_topic_in_section (section_id, name),
    FOREIGN KEY (section_id) REFERENCES forum_section (id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL,
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_messages
(
    hidden BOOLEAN NOT NULL DEFAULT 0,
    current_event_id BIGINT UNSIGNED REFERENCES forum_publication_event(id),
    id         INT PRIMARY KEY AUTO_INCREMENT,
    topic_id   INT      NOT NULL,
    content    TEXT     NOT NULL,
    admin_note TEXT,
    user_id    INT UNSIGNED,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    FOREIGN KEY (topic_id) REFERENCES forum_topic (id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_topic (topic_id),
    INDEX idx_topic_date (topic_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_read_tracker
(
    user_id   INT UNSIGNED NOT NULL,
    topic_id  INT          NOT NULL,
    last_read DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, topic_id),
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE,
    FOREIGN KEY (topic_id) REFERENCES forum_topic (id) ON DELETE CASCADE
) ENGINE=InnoDB;

DELIMITER //
# @todo Подумать как обновлять количество у родительских разделов
CREATE TRIGGER IF NOT EXISTS after_message_insert
    AFTER INSERT
    ON forum_messages
    FOR EACH ROW
BEGIN
    UPDATE forum_topic
    SET messages   = messages + 1,
        updated_at = CURRENT_TIMESTAMP
    WHERE id = NEW.topic_id;
END//
CREATE TRIGGER IF NOT EXISTS after_message_delete
    AFTER DELETE
    ON forum_messages
    FOR EACH ROW
BEGIN
    UPDATE forum_topic
    SET messages = messages - 1
    WHERE id = OLD.topic_id;
END//
DELIMITER ;
INSERT IGNORE INTO role (module, name, description)
VALUES ('forum', 'root', 'Администраторы');
INSERT IGNORE INTO role (module, name, description)
VALUES ('forum', 'user', 'Пользователи');

INSERT IGNORE INTO right_item (name, module, description)
VALUES ('section.add', 'forum', 'Добавление раздела');
INSERT IGNORE INTO right_item (name, module, description)
VALUES ('topic.add', 'forum', 'Добавление темы');
INSERT IGNORE INTO right_item (name, module, description)
VALUES ('message.add', 'forum', 'Добавление сообщения');
INSERT IGNORE INTO right_item (name, module, description)
VALUES ('message.manage', 'forum', 'Управление сообщениями');
INSERT IGNORE INTO right_item (name, module, description)
VALUES ('user.manage', 'forum', 'Управление пользователями');

SET @root_role_id = (SELECT id
                     FROM role
                     WHERE module = 'forum'
                       AND name = 'root'
                     LIMIT 1);
SET @user_role_id = (SELECT id
                     FROM role
                     WHERE module = 'forum'
                       AND name = 'user'
                     LIMIT 1);

SET @right_section_add = (SELECT id
                          FROM right_item
                          WHERE module = 'forum'
                            AND name = 'section.add'
                          LIMIT 1);
SET @right_topic_add = (SELECT id
                        FROM right_item
                        WHERE module = 'forum'
                          AND name = 'topic.add'
                        LIMIT 1);
SET @right_message_add = (SELECT id
                          FROM right_item
                          WHERE module = 'forum'
                            AND name = 'message.add'
                          LIMIT 1);
SET @right_message_manage = (SELECT id
                             FROM right_item
                             WHERE module = 'forum'
                               AND name = 'message.manage'
                             LIMIT 1);

DELIMITER //
IF @root_role_id IS NULL OR @user_role_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Roles not found';
END IF//

IF @right_section_add IS NULL OR @right_topic_add IS NULL OR @right_message_add IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Rights not found';
END IF//
DELIMITER ;

INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@root_role_id, @right_section_add);

INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@root_role_id, @right_message_manage);

INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@user_role_id, @right_topic_add);

INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@user_role_id, @right_message_add);


INSERT IGNORE INTO right_item (name, module, description)
VALUES ('topic.manage', 'forum', 'Управление темами');
SET @right_topic_manage = (SELECT id
                           FROM right_item
                           WHERE module = 'forum'
                             AND name = 'topic.manage'
                           LIMIT 1);
INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@root_role_id, @right_topic_manage);

INSERT IGNORE INTO right_item (name, module, description)
VALUES ('section.manage', 'forum', 'Управление разделами');
SET @right_section_manage = (SELECT id
                             FROM right_item
                             WHERE module = 'forum'
                               AND name = 'section.manage'
                             LIMIT 1);
INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@root_role_id, @right_section_manage);

SET @right_user_manage = (SELECT id
                          FROM right_item
                          WHERE module = 'forum'
                            AND name = 'user.manage'
                          LIMIT 1);
INSERT IGNORE INTO role_right (role_id, right_id)
VALUES (@root_role_id, @right_user_manage);


CREATE SQL SECURITY INVOKER VIEW v_forum_eligible_user AS
SELECT u.id, u.auth_version
FROM user u JOIN forum_user f ON f.user_id=u.id
JOIN legal_release r ON r.is_current=1
JOIN legal_agreement e ON e.active_subject=u.subject_key AND e.kind='rules' AND e.document_code=r.rules_code
JOIN legal_agreement g ON g.active_subject=u.subject_key AND g.kind='consent' AND g.document_code=r.consent_code
WHERE u.confirmed=1 AND u.closed_at IS NULL AND u.actor_kind='self'
    AND (u.blocked_to IS NULL OR u.blocked_to<NOW()) AND (f.blocked_to IS NULL OR f.blocked_to<NOW());

CREATE SQL SECURITY INVOKER VIEW v_forum_public_topic AS
SELECT t.id,t.name,t.section_id,t.user_id,t.created_at,t.priority,t.current_event_id,
    (SELECT COUNT(*) FROM forum_messages m WHERE m.topic_id=t.id AND m.hidden=0 AND m.current_event_id IS NOT NULL) messages,
    COALESCE((SELECT MAX(m.created_at) FROM forum_messages m WHERE m.topic_id=t.id AND m.hidden=0 AND m.current_event_id IS NOT NULL),t.created_at) updated_at
FROM forum_topic t WHERE t.hidden=0 AND t.current_event_id IS NOT NULL;

CREATE SQL SECURITY INVOKER VIEW v_forum_public_messages AS
SELECT m.id,m.topic_id,m.user_id,m.created_at,m.content,m.current_event_id
FROM forum_messages m JOIN v_forum_public_topic t ON t.id=m.topic_id
WHERE m.hidden=0 AND m.current_event_id IS NOT NULL;
