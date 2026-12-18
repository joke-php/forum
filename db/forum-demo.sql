-- 1. Пользователи (создаем базовых пользователей для форума)
 INSERT INTO user (id, subject_key, email, password, confirmed, created_at, last_visit)
 VALUES (1, RANDOM_BYTES(16), 'voral@example.com', '$2y$10$demo_hash_password_1', TRUE, '2026-09-01 10:00:00', '2026-10-22 12:00:00'),
        (2, RANDOM_BYTES(16), 'alex@example.com', '$2y$10$demo_hash_password_2', TRUE, '2026-09-05 14:30:00', '2026-10-21 09:15:00'),
        (3, RANDOM_BYTES(16), 'maria@example.com', '$2y$10$demo_hash_password_3', TRUE, '2026-09-10 11:20:00', '2026-10-20 18:45:00'),
        (4, RANDOM_BYTES(16), 'dmitry@example.com', '$2y$10$demo_hash_password_4', TRUE, '2026-09-15 16:00:00', '2026-10-22 08:30:00'),
        (5, RANDOM_BYTES(16), 'elena@example.com', '$2y$10$demo_hash_password_5', TRUE, '2026-09-20 09:45:00', '2026-10-19 22:10:00');

-- Профили пользователей форума (никнеймы)
INSERT INTO forum_user (user_id, author_key, nickname)
VALUES (1, RANDOM_BYTES(16), 'Voral'),
       (2, RANDOM_BYTES(16), 'Alex'),
       (3, RANDOM_BYTES(16), 'Maria'),
       (4, RANDOM_BYTES(16), 'Dmitry'),
       (5, RANDOM_BYTES(16), 'Elena');
ALTER TABLE forum_user AUTO_INCREMENT 6;
-- 2. Разделы форума (Categories & Subcategories)
-- Корневые разделы
INSERT INTO forum_section (id, name, slug, parent_id, sort, description)
VALUES (1, 'Веб-разработка', 'web-development', NULL, 100, 'Все о создании сайтов'),
       (2, 'Базы данных', 'databases', NULL, 200, 'SQL, NoSQL и оптимизация'),
       (3, 'DevOps и инструменты', 'devops', NULL, 300, 'Docker, CI/CD, Git');

-- Подразделы Веб-разработки
INSERT INTO forum_section (id, name, slug, parent_id, sort, description)
VALUES (101, 'PHP', 'php', 1, 101, 'Разработка на PHP 8+'),
       (102, 'JavaScript', 'javascript', 1, 102, 'Frontend и Node.js'),
       (103, 'CSS и верстка', 'css', 1, 103, 'Стилизация и адаптивность');

-- Подразделы Баз данных
INSERT INTO forum_section (id, name, slug, parent_id, sort, description)
VALUES (201, 'MySQL', 'mysql', 2, 201, 'Самая популярная СУБД'),
       (202, 'PostgreSQL', 'postgresql', 2, 202, 'Продвинутая объектно-реляционная СУБД');

-- Подразделы DevOps
INSERT INTO forum_section (id, name, slug, parent_id, sort, description)
VALUES (301, 'Docker', 'docker', 3, 301, 'Контейнеризация приложений'),
       (302, 'CI/CD', 'ci-cd', 3, 302, 'Непрерывная интеграция и доставка'),
       (303, 'Git', 'git', 3, 303, 'Контроль версий');
ALTER TABLE forum_section AUTO_INCREMENT 303;
-- 3. Топики (Topics)
delete from forum_messages where id < 10000000;
delete from forum_topic where id < 10000000;

-- PHP Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (1001, 'DI-контейнер в PHP 8.5', 101, 1, '2026-10-10 10:00:00', '2026-10-14 12:00:00', 0, 500),
       (1002, 'Middleware паттерн', 101, 4, '2026-10-11 14:00:00', '2026-10-13 16:00:00', 0, 500),
       (1004, 'Обработка JSON запросов', 101, 3, '2026-10-12 11:00:00', '2026-10-15 10:00:00', 0, 500);

-- JavaScript Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (1005, 'Асинхронность в JS', 102, 5, '2026-10-11 10:00:00', '2026-10-12 15:00:00', 0, 500),
       (1006, 'TypeScript vs JavaScript', 102, 4, '2026-10-12 12:00:00', '2026-10-14 18:00:00', 0, 500);

-- CSS Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (1008, 'Flexbox или Grid?', 103, 2, '2026-10-10 11:00:00', '2026-10-11 14:00:00', 0, 500),
       (1009, 'CSS переменные', 103, 1, '2026-10-09 10:00:00', '2026-10-10 12:00:00', 0, 500),
       (1010, 'Адаптивная верстка', 103, 4, '2026-10-12 09:00:00', '2026-10-15 11:00:00', 0, 500),
       (1011, 'Как выровнять блок', 103, null, '2026-10-14 09:00:00', '2026-10-15 11:00:00', 0, 500);

-- MySQL Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (2001, 'Оптимизация запросов', 201, 3, '2026-10-11 10:00:00', '2026-10-13 12:00:00', 0, 500),
       (2003, 'Транзакции в MySQL', 201, 5, '2026-10-12 14:00:00', '2026-10-14 16:00:00', 0, 500);

-- PostgreSQL Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (2004, 'JSONB тип данных', 202, 4, '2026-10-11 11:00:00', '2026-10-12 13:00:00', 0, 500),
       (2005, 'Миграции базы данных', 202, 1, '2026-10-12 10:00:00', '2026-10-15 09:00:00', 0, 500);

-- Docker Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (3001, 'Multi-stage builds', 301, 5, '2026-10-12 10:00:00', '2026-10-14 11:00:00', 0, 500),
       (3002, 'Docker Compose для разработки', 301, 4, '2026-10-13 09:00:00', '2026-10-15 14:00:00', 0, 500),
       (3003, 'Оптимизация Docker образов', 301, 1, '2026-10-11 16:00:00', '2026-10-13 10:00:00', 0, 500);

-- CI/CD Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (3005, 'GitHub Actions для PHP', 302, 2, '2026-10-10 14:00:00', '2026-10-12 16:00:00', 0, 500),
       (3006, 'Автоматический деплой', 302, 5, '2026-10-13 11:00:00', '2026-10-15 12:00:00', 0, 500),
       (3007, 'Тестирование в pipeline', 302, 3, '2026-10-10 13:00:00', '2026-10-11 15:00:00', 0, 500);

-- Git Topics
INSERT INTO forum_topic (id, name, section_id, user_id, created_at, updated_at, messages, priority)
VALUES (3008, 'Git flow стратегия', 303, 1, '2026-10-12 09:00:00', '2026-10-14 10:00:00', 0, 500),
       (3009, 'Interactive rebase', 303, 2, '2026-10-11 15:00:00', '2026-10-13 11:00:00', 0, 500);
ALTER TABLE forum_section AUTO_INCREMENT 3010;
-- 4. Сообщения (Messages)
-- Топик 1001: DI-контейнер
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1001, 'Как лучше реализовать автовайринг?', 1, '2026-10-10 10:00:00'),
       (1001, 'Используй reflection API.', 2, '2026-10-11 10:00:00'),
       (1001, 'Смотри примеры в Symfony.', 3, '2026-10-12 14:00:00'),
       (1001, 'Спасибо, разобрался!', 1, '2026-10-14 12:00:00');

-- Топик 1002: Middleware
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1002, 'Как передать данные между мидлварами?', 4, '2026-10-11 14:00:00'),
       (1002, 'Через request attributes.', 5, '2026-10-12 09:00:00'),
       (1002, 'Понял, попробую.', 4, '2026-10-13 16:00:00');

-- Топик 1004: JSON
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1004, 'Как правильно парсить php://input?', 3, '2026-10-12 11:00:00'),
       (1004, 'file_get_contents + json_decode.', 1, '2026-10-12 15:00:00'),
       (1004, 'Не забудь про проверку Content-Type.', 4, '2026-10-13 10:00:00'),
       (1004, 'И обработку ошибок JSON.', 5, '2026-10-14 09:00:00'),
       (1004, 'Отлично, всё работает!', 3, '2026-10-15 10:00:00');

-- Топик 1005: Async JS
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1005, 'Promise или async/await?', 5, '2026-10-11 10:00:00'),
       (1005, 'Async/await чище читается.', 2, '2026-10-12 15:00:00');

-- Топик 1006: TS vs JS
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1006, 'Стоит ли переходить на TS?', 4, '2026-10-12 12:00:00'),
       (1006, 'Для больших проектов - да.', 3, '2026-10-13 10:00:00'),
       (1006, 'Типизация спасает от багов.', 1, '2026-10-13 14:00:00'),
       (1006, 'Убедили, начну изучать.', 4, '2026-10-14 18:00:00');

-- Топик 1008: Flex/Grid
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1008, 'Что лучше использовать?', 2, '2026-10-10 11:00:00'),
       (1008, 'Grid для layout, Flexbox для компонентов.', 5, '2026-10-11 10:00:00'),
       (1008, 'Логично, спасибо!', 2, '2026-10-11 14:00:00');

-- Топик 1009: CSS vars
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1009, 'Поддержка в старых браузерах?', 1, '2026-10-09 10:00:00'),
       (1009, 'IE не поддерживает, нужен fallback.', 3, '2026-10-10 12:00:00');

-- Топик 1010: Adaptive
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1010, 'Mobile-first или desktop-first?', 4, '2026-10-12 09:00:00'),
       (1010, 'Mobile-first современнее.', 5, '2026-10-13 10:00:00'),
       (1010, 'Меньше медиа-запросов нужно.', 1, '2026-10-14 11:00:00'),
       (1010, 'Согласен с mobile-first.', 2, '2026-10-14 16:00:00'),
       (1010, 'Переделаю проект под mobile-first.', 4, '2026-10-15 11:00:00');

INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (1011, 'Не понимаю как это делать', null, '2026-10-14 15:00:00'),
       (1011, 'Задай вопрос точнее', 2, '2026-10-15 11:00:00');

-- Топик 2001: MySQL Opt
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (2001, 'Как ускорить медленные SELECT?', 3, '2026-10-11 10:00:00'),
       (2001, 'Добавь индексы на часто используемые поля.', 1, '2026-10-12 10:00:00'),
       (2001, 'Проверю EXPLAIN, спасибо!', 3, '2026-10-13 12:00:00');

-- Топик 2003: Transactions
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (2003, 'Когда использовать транзакции?', 5, '2026-10-12 14:00:00'),
       (2003, 'При атомарных операциях.', 4, '2026-10-13 09:00:00'),
       (2003, 'Для целостности данных обязательно.', 1, '2026-10-13 14:00:00'),
       (2003, 'Поняла, внедрю в проект.', 5, '2026-10-14 16:00:00');

-- Топик 2004: JSONB
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (2004, 'Преимущества JSONB перед JSON?', 4, '2026-10-11 11:00:00'),
       (2004, 'JSONB бинарный, быстрее индексация.', 3, '2026-10-12 13:00:00');

-- Топик 2005: Migrations
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (2005, 'Какой инструмент для миграций выбрать?', 1, '2026-10-12 10:00:00'),
       (2005, 'Phinx или Doctrine Migrations.', 2, '2026-10-13 10:00:00'),
       (2005, 'Liquibase тоже хорош.', 5, '2026-10-14 09:00:00'),
       (2005, 'Я за Phinx, простой и понятный.', 4, '2026-10-14 14:00:00'),
       (2005, 'Попробую Phinx.', 1, '2026-10-15 09:00:00');

-- Топик 3001: Multi-stage
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3001, 'Зачем нужны multi-stage сборки?', 5, '2026-10-12 10:00:00'),
       (3001, 'Уменьшают размер финального образа.', 1, '2026-10-13 10:00:00'),
       (3001, 'Круто, внедрю в проект!', 5, '2026-10-14 11:00:00');

-- Топик 3002: Compose
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3002, 'Как организовать dev окружение?', 4, '2026-10-13 09:00:00'),
       (3002, 'Volume для кода, отдельный сервис для БД.', 3, '2026-10-14 10:00:00'),
       (3002, 'И не забудь про .env файлы.', 2, '2026-10-14 16:00:00'),
       (3002, 'Отлично, всё настроил!', 4, '2026-10-15 14:00:00');

-- Топик 3003: Alpine
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3003, 'Alpine или Debian base image?', 1, '2026-10-11 16:00:00'),
       (3003, 'Alpine меньше, но могут быть проблемы с glibc.', 5, '2026-10-13 10:00:00');

-- Топик 3005: GitHub Actions
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3005, 'Как настроить PHPUnit в CI?', 2, '2026-10-10 14:00:00'),
       (3005, 'Используй shivammathur/setup-php action.', 1, '2026-10-11 10:00:00'),
       (3005, 'Работает, спасибо!', 2, '2026-10-12 16:00:00');

-- Топик 3006: Deploy
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3006, 'Лучшие практики деплоя?', 5, '2026-10-13 11:00:00'),
       (3006, 'Blue-green deployment надежнее.', 4, '2026-10-14 09:00:00'),
       (3006, 'И rollback план обязателен.', 3, '2026-10-14 14:00:00'),
       (3006, 'Canary releases тоже хороши.', 1, '2026-10-15 10:00:00'),
       (3006, 'Много полезной информации!', 5, '2026-10-15 12:00:00');

-- Топик 3007: Testing
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3007, 'Какие тесты запускать в CI?', 3, '2026-10-10 13:00:00'),
       (3007, 'Unit и integration обязательно.', 2, '2026-10-11 15:00:00');

-- Топик 3008: Git Flow
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3008, 'Стоит ли использовать Git Flow?', 1, '2026-10-12 09:00:00'),
       (3008, 'Для больших команд - да.', 5, '2026-10-13 10:00:00'),
       (3008, 'GitHub Flow проще для небольших проектов.', 4, '2026-10-13 16:00:00'),
       (3008, 'Выберу GitHub Flow тогда.', 1, '2026-10-14 10:00:00');

-- Топик 3009: Rebase
INSERT INTO forum_messages (topic_id, content, user_id, created_at)
VALUES (3009, 'Когда использовать rebase вместо merge?', 2, '2026-10-11 15:00:00'),
       (3009, 'Rebase для чистой истории.', 3, '2026-10-12 10:00:00'),
       (3009, 'Но осторожно с публичными ветками!', 2, '2026-10-13 11:00:00');

UPDATE forum_topic ft
    JOIN (
        SELECT
            topic_id,
            MAX(created_at) AS latest_message_date
        FROM forum_messages
        GROUP BY topic_id
    ) fm ON ft.id = fm.topic_id
SET ft.updated_at = fm.latest_message_date;

-- 5. Тестовый выпуск и история публикаций только для чистого демостенда.
START TRANSACTION;
SET @demo_start = '2026-09-01 00:00:00';
SET @rules = 'Демонстрационные правила. Обсуждайте темы уважительно. Не публикуйте личные данные и секреты.';
SET @consent = 'Тестовое согласие на обработку вымышленных адреса почты и никнейма для создания демонстрационной учётной записи.';
SET @privacy = 'Тестовая политика. На стенде хранятся данные учебных аккаунтов и сообщения. Используйте только вымышленные данные.';

INSERT INTO legal_document (code, kind, title, body, sha256, archived_at)
VALUES ('rules-demo-1', 'rules', 'Правила демофорума', @rules, UNHEX(SHA2(@rules, 256)), @demo_start),
       ('consent-demo-1', 'consent', 'Тестовое согласие', @consent, UNHEX(SHA2(@consent, 256)), @demo_start),
       ('privacy-demo-1', 'privacy', 'Тестовая политика конфиденциальности', @privacy, UNHEX(SHA2(@privacy, 256)), @demo_start);

INSERT INTO legal_release (rules_code, consent_code, privacy_code, rules_label, consent_label, publish_label, starts_at)
VALUES ('rules-demo-1', 'consent-demo-1', 'privacy-demo-1', 'Принимаю правила демофорума',
        'Даю тестовое согласие на обработку данных', 'Опубликовать на демофоруме', @demo_start);
SET @demo_release = LAST_INSERT_ID();

-- Для каждого учебного аккаунта оба решения относятся к одной регистрации.
INSERT INTO legal_agreement (subject_key, kind, document_code, release_id, accepted_at, channel, actor_kind, request_key, receipt_key)
SELECT u.subject_key, d.kind, d.code, @demo_release, u.created_at, 'register', 'self', LEFT(UNHEX(SHA2(CONCAT('demo-register-', u.id), 256)), 16), RANDOM_BYTES(16)
FROM user u CROSS JOIN legal_document d
WHERE u.id BETWEEN 1 AND 5 AND d.code IN ('rules-demo-1', 'consent-demo-1');

-- Формат PublicationService::digest v1. Перед каждой строкой идут четыре байта её длины в сетевом порядке.
INSERT INTO forum_publication_event
    (request_key, operation, topic_id, message_id, revision, digest, format, occurred_at,
     actor_key, actor_kind, rules_code, release_id, accepted_at, acceptance_ref, auth_method)
SELECT RANDOM_BYTES(16), p.op, p.topic_id, p.id, 1,
       UNHEX(SHA2(CONCAT(
           0x00000002, 'v1',
           UNHEX(LPAD(HEX(LENGTH(p.op)), 8, '0')), p.op,
           UNHEX(LPAD(HEX(LENGTH(p.topic_id)), 8, '0')), p.topic_id,
           UNHEX(LPAD(HEX(LENGTH(p.id)), 8, '0')), p.id,
           UNHEX(LPAD(HEX(LENGTH(p.subject)), 8, '0')), p.subject,
           UNHEX(LPAD(HEX(LENGTH(p.content)), 8, '0')), p.content
       ), 256)), 'v1', p.created_at, COALESCE(f.author_key, RANDOM_BYTES(16)), 'self', 'rules-demo-1', @demo_release,
       COALESCE(a.accepted_at, @demo_start), COALESCE(a.receipt_key, RANDOM_BYTES(16)), 'demo'
FROM (
    SELECT m.id, m.topic_id, m.user_id, m.content, m.created_at,
           IF(m.id = first_message.id, 'topic_create', 'reply_create') AS op,
           IF(m.id = first_message.id, t.name, '') AS subject
    FROM forum_messages m
    JOIN forum_topic t ON t.id = m.topic_id
    JOIN (SELECT topic_id, MIN(id) AS id FROM forum_messages GROUP BY topic_id) first_message ON first_message.topic_id = t.id
    WHERE m.current_event_id IS NULL AND t.current_event_id IS NULL
) p
-- У первой публикации темы 1011 удалён автор. Сохраняем её без профиля.
LEFT JOIN user u ON u.id = p.user_id
LEFT JOIN forum_user f ON f.user_id = u.id
LEFT JOIN legal_agreement a ON a.subject_key = u.subject_key AND a.release_id = @demo_release AND a.kind = 'rules'
WHERE a.id IS NOT NULL OR (p.topic_id = 1011 AND p.user_id IS NULL)
ORDER BY p.id;

UPDATE forum_topic t JOIN forum_publication_event e ON e.topic_id = t.id AND e.operation = 'topic_create'
SET t.current_event_id = e.id WHERE e.release_id = @demo_release;
UPDATE forum_messages m JOIN forum_publication_event e ON e.message_id = m.id
SET m.current_event_id = e.id WHERE e.release_id = @demo_release;
COMMIT;
