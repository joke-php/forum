CREATE TABLE password_reset
(
    user_id      INT UNSIGNED PRIMARY KEY REFERENCES user (id) ON DELETE CASCADE,
    auth_version INT UNSIGNED NOT NULL,
    expires_at   DATETIME(6)  NOT NULL,
    token_digest BINARY(32) UNIQUE,
    token_until  DATETIME(6),
    INDEX (expires_at)
) ENGINE = InnoDB;

CREATE TABLE mail_queue
(
    id             BIGINT UNSIGNED                                           NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind           ENUM ('registration','password_reset','password_changed') NOT NULL,
    user_id        INT UNSIGNED                                              NOT NULL,
    event_key      VARBINARY(128)                                            NOT NULL,
    auth_version   INT UNSIGNED,
    created_at     DATETIME(6)                                               NOT NULL,
    expires_at     DATETIME(6)                                               NOT NULL,
    state          ENUM ('queued','sending','sent')                          NOT NULL,
    attempts       INT UNSIGNED                                              NOT NULL DEFAULT 0,
    next_try_at    DATETIME(6)                                               NOT NULL,
    reservation    BINARY(16),
    reserved_until DATETIME(6),
    UNIQUE KEY mail_event (event_key),
    INDEX mail_ready (state, next_try_at, reserved_until),
    INDEX mail_expiry (expires_at),
    CONSTRAINT mail_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE = InnoDB;

INSERT INTO mail_queue(kind, user_id, event_key, created_at, expires_at, state, attempts, next_try_at)
SELECT 'registration',
       user_id,
       CONCAT('registration:', user_id),
       UTC_TIMESTAMP(6),
       expires_at,
       state,
       attempts,
       next_try_at
FROM registration_delivery;

ALTER TABLE registration_delivery
    DROP INDEX state,
    DROP COLUMN state,
    DROP COLUMN attempts,
    DROP COLUMN next_try_at;
