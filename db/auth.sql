CREATE TABLE IF NOT EXISTS user
(
    id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    email          VARCHAR(255) NOT NULL UNIQUE,
    password       VARCHAR(255) NOT NULL,
    subject_key    BINARY(16) NOT NULL UNIQUE,
    actor_kind     ENUM('self','representative') NOT NULL DEFAULT 'self',
    confirmed      BOOLEAN NOT NULL DEFAULT 0,
    closed_at      DATETIME(6),
    purge_by       DATETIME(6),
    blocked_to     DATETIME     NULL,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_visit     DATETIME,
    auth_version   INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_email (email),
    INDEX idx_user_purge (confirmed, purge_by),
    CHECK (confirmed IN (0,1) AND (closed_at IS NULL OR confirmed=0))
) ENGINE=InnoDB;

CREATE TABLE user_remember_tokens
(
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    token          VARCHAR(64)  NOT NULL UNIQUE,
    expires_at     DATETIME     NOT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    auth_version   INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_user_id (user_id),
    INDEX idx_token (token),
    INDEX idx_expires_at (expires_at),
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role
(
    id          INT PRIMARY KEY AUTO_INCREMENT,
    module      VARCHAR(255) NOT NULL,
    name        VARCHAR(255) NOT NULL,
    description TEXT,
    UNIQUE KEY (module, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_role
(
    user_id INT UNSIGNED NOT NULL,
    role_id INT NOT NULL,
    PRIMARY KEY (user_id, role_id),
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES role (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS right_item
(
    id          INT PRIMARY KEY AUTO_INCREMENT,
    name        VARCHAR(255) NOT NULL,
    module      VARCHAR(255) NOT NULL,
    description TEXT,
    UNIQUE KEY (module, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_right
(
    role_id  INT NOT NULL,
    right_id INT NOT NULL,
    PRIMARY KEY (role_id, right_id),
    FOREIGN KEY (role_id) REFERENCES role (id) ON DELETE CASCADE,
    FOREIGN KEY (right_id) REFERENCES right_item (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_right
(
    user_id  INT UNSIGNED NOT NULL,
    right_id INT NOT NULL,
    PRIMARY KEY (user_id, right_id),
    FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE,
    FOREIGN KEY (right_id) REFERENCES right_item (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE legal_document (
    code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    kind ENUM('rules','consent','privacy') NOT NULL,
    title VARCHAR(255) NOT NULL, body MEDIUMBLOB NOT NULL,
    sha256 BINARY(32) NOT NULL, archived_at DATETIME(6) NOT NULL,
    UNIQUE(kind, code)
) ENGINE=InnoDB;

CREATE TABLE legal_release (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rules_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL REFERENCES legal_document(code),
    consent_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL REFERENCES legal_document(code),
    privacy_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL REFERENCES legal_document(code),
    rules_label VARCHAR(512) NOT NULL, consent_label VARCHAR(512) NOT NULL, publish_label VARCHAR(512) NOT NULL,
    starts_at DATETIME(6) NOT NULL UNIQUE, ends_at DATETIME(6),
    -- Для завершённых выпусков значение NULL допускает несколько записей в уникальном индексе.
    is_current TINYINT AS (IF(ends_at IS NULL, 1, NULL)) PERSISTENT,
    UNIQUE KEY uq_legal_release_current (is_current),
    CHECK (ends_at IS NULL OR ends_at > starts_at)
) ENGINE=InnoDB;

CREATE TABLE legal_agreement (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject_key BINARY(16) NOT NULL,
    kind ENUM('rules','consent') NOT NULL,
    document_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL REFERENCES legal_document(code),
    release_id BIGINT UNSIGNED NOT NULL REFERENCES legal_release(id),
    accepted_at DATETIME(6) NOT NULL,
    channel ENUM('register','renewal') NOT NULL,
    actor_kind ENUM('self','representative') NOT NULL,
    request_key BINARY(16) NOT NULL, receipt_key BINARY(16) NOT NULL UNIQUE,
    ended_at DATETIME(6),
    end_reason ENUM('withdrawal','closure','superseded','expired'),
    end_channel ENUM('renewal','cabinet','operator','expiry'),
    end_request_key BINARY(16), end_case_key BINARY(16),
    purge_at DATETIME(6),
    hold_case_key BINARY(16), hold_review_at DATETIME(6),
    -- Только действующее решение требует наличия аккаунта. История сохраняется после его удаления.
    active_subject BINARY(16) AS (IF(ended_at IS NULL, subject_key, NULL)) PERSISTENT,
    UNIQUE KEY uq_legal_agreement_active (active_subject, kind),
    FOREIGN KEY (active_subject) REFERENCES user(subject_key),
    UNIQUE (request_key, kind), UNIQUE (end_request_key, kind),
    INDEX (subject_key, id), INDEX (purge_at, id),
    CHECK ((hold_case_key IS NULL) = (hold_review_at IS NULL)),
    CHECK ((ended_at IS NULL AND end_reason IS NULL AND end_channel IS NULL
            AND end_request_key IS NULL AND end_case_key IS NULL AND purge_at IS NULL)
        OR (ended_at IS NOT NULL AND ended_at >= accepted_at AND end_reason IS NOT NULL
            AND end_channel IS NOT NULL AND end_request_key IS NOT NULL
            AND (end_channel = 'operator') = (end_case_key IS NOT NULL)
            AND purge_at IS NOT NULL AND purge_at > ended_at))
) ENGINE=InnoDB;

-- Реквизиты принятия неизменяемы, прекращение фиксируется один раз. Запрет удаления независим.
DELIMITER //
CREATE TRIGGER protect_legal_agreement BEFORE UPDATE ON legal_agreement
FOR EACH ROW
BEGIN
    IF NEW.id <> OLD.id OR NEW.subject_key <> OLD.subject_key OR NEW.kind <> OLD.kind
        OR BINARY NEW.document_code <> BINARY OLD.document_code OR NEW.release_id <> OLD.release_id
        OR NEW.accepted_at <> OLD.accepted_at OR NEW.channel <> OLD.channel
        OR NEW.actor_kind <> OLD.actor_kind OR NEW.request_key <> OLD.request_key
        OR NEW.receipt_key <> OLD.receipt_key
        OR (OLD.ended_at IS NOT NULL AND NOT (
            NEW.ended_at <=> OLD.ended_at AND NEW.end_reason <=> OLD.end_reason
            AND NEW.end_channel <=> OLD.end_channel AND NEW.end_request_key <=> OLD.end_request_key
            AND NEW.end_case_key <=> OLD.end_case_key AND NEW.purge_at <=> OLD.purge_at
        )) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable_agreement';
    END IF;
END//
DELIMITER ;

CREATE TABLE registration_delivery (
    user_id INT UNSIGNED PRIMARY KEY REFERENCES user(id) ON DELETE CASCADE,
    expires_at DATETIME(6) NOT NULL, token_until DATETIME(6),
    token_digest BINARY(32) UNIQUE, INDEX(expires_at)
) ENGINE=InnoDB;

CREATE TABLE password_reset (
    user_id INT UNSIGNED PRIMARY KEY REFERENCES user(id) ON DELETE CASCADE,
    auth_version INT UNSIGNED NOT NULL,
    expires_at DATETIME(6) NOT NULL,
    token_digest BINARY(32) UNIQUE,
    token_until DATETIME(6),
    INDEX(expires_at)
) ENGINE=InnoDB;

CREATE TABLE mail_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('registration','password_reset','password_changed') NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    event_key VARBINARY(128) NOT NULL,
    auth_version INT UNSIGNED,
    created_at DATETIME(6) NOT NULL,
    expires_at DATETIME(6) NOT NULL,
    state ENUM('queued','sending','sent') NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    next_try_at DATETIME(6) NOT NULL,
    reservation BINARY(16),
    reserved_until DATETIME(6),
    UNIQUE KEY mail_event (event_key),
    INDEX mail_ready (state,next_try_at,reserved_until),
    INDEX mail_expiry (expires_at),
    CONSTRAINT mail_user FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE
) ENGINE=InnoDB;
