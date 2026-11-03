<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

# Техническое задание: AI Job Hunter

## 1. Описание проекта

Необходимо разработать **AI Job Hunter** — автономную систему поиска вакансий и автоматической отправки откликов через Telegram-бота.

Система должна самостоятельно искать подходящие вакансии на LinkedIn, HH.ru, карьерных сайтах компаний и других доступных площадках.

Каждый день в 09:00 по московскому времени Telegram-бот должен присылать пользователю подборку из 5–10 подходящих вакансий.

Пользователь выбирает интересующие вакансии нажатием кнопки «Откликнуться на CompanyName».

После нажатия система самостоятельно генерирует персонализированное сопроводительное письмо, прикладывает резюме и отправляет отклик работодателю доступным способом.

**Ключевое требование:** система должна работать автономно в облаке, даже когда компьютер пользователя выключен.

## 2. Технологический стек

Основные технологии:

- PHP 8.5.
- Laravel 13.
- SQLite.
- OpenAI API.
- Telegram Bot API.
- Laravel Scheduler.
- Laravel Database Queue.
- Gmail API для отправки email.
- Playwright для автоматизации браузера при необходимости.
- Composer.
- PHPUnit или Pest.

Инфраструктура пока не выбрана окончательно.

Рассматриваются AWS Lambda + Bref и VPS. При выборе учитывать, что SQLite требует постоянного хранилища, а автоматизация браузера — подходящего окружения для запуска Chromium.

Предпочтительна минимальная стоимость инфраструктуры, в идеале бесплатный тариф.

Не использовать Lumen, TypeScript или Hono в качестве основного backend-стека.

## 3. Профиль кандидата

Система предназначена для одного пользователя.

Профессиональный профиль:

- Специализация: Middle PHP/Laravel Backend Developer.
- Коммерческий опыт: 3 года.
- Основной стек: PHP, Laravel, PostgreSQL, MySQL, Redis, RabbitMQ, Docker, REST API, Linux, DDD, микросервисная архитектура.
- Дополнительный стек: Go (без коммерческого опыта), Symfony, JavaScript, Vue.
- Английский: B1.
- Желаемая зарплата: от 180 000 рублей net в месяц.
- Предпочтительный формат: удалённая работа.
- География: вакансии, доступные кандидатам из России; международные вакансии при возможности удалённого сотрудничества или релокации.
- Уровень: Middle PHP Developer / Laravel Developer / Backend Developer.
- Дополнительно рассматривать Fullstack PHP/JS и Go-вакансии, если требования соответствуют опыту.

Профиль кандидата, требования к вакансиям и резюме должны быть конфигурируемыми.

## 4. Поиск вакансий

Реализовать модуль VacancySearch.

Источники:

1. LinkedIn.
2. HH.ru.
3. Карьерные сайты компаний.
4. Другие доступные источники вакансий.

Использовать официальные API там, где они доступны, и разрешённые способы получения данных.

Предусмотреть интерфейс `VacancyProviderInterface`, позволяющий добавлять новые источники без изменения основной бизнес-логики.

Для каждой вакансии собирать:

- Уникальный ID и источник.
- Название компании.
- Название должности.
- Описание.
- Требования.
- Зарплатную вилку, если указана.
- Формат работы.
- Географические ограничения.
- Требования к английскому.
- URL вакансии.
- Доступные способы отклика.
- Дату публикации или обнаружения.

Исключать дубликаты и ранее отправленные пользователю вакансии.

## 5. AI-анализ вакансий

Использовать OpenAI API.

AI должен:

1. Анализировать требования вакансии.
2. Сравнивать их с профилем кандидата.
3. Оценивать соответствие по шкале 0–100.
4. Проверять наличие ограничений по стране, релокации, языку и оформлению.
5. Выявлять критические несоответствия.
6. Формировать краткое объяснение оценки.
7. Отбирать 5–10 наиболее подходящих вакансий.

Оценка AI является эвристической, а не объективной вероятностью трудоустройства.

Не считать вакансию доступной кандидатам из России, если информация об этом отсутствует. В таком случае устанавливать статус `unknown`.

Использовать структурированный JSON-ответ и валидацию результата.

## 6. Telegram-бот

Ежедневно в 09:00 по часовому поясу Europe/Moscow отправлять подборку вакансий.

Пример сообщения:

**Middle PHP Developer — CompanyName**

Зарплата: 180 000–230 000 ₽\
Формат: Remote\
Стек: PHP, Laravel, PostgreSQL, Redis\
Английский: B1\
Соответствие: 91/100

AI-анализ: требования хорошо соответствуют опыту кандидата.

Ссылка: URL вакансии.

Кнопка: **«Откликнуться на CompanyName»**.

После нажатия:

1. Проверить Telegram ID пользователя.
2. Проверить, не был ли отклик уже отправлен.
3. Создать задачу отправки отклика.
4. Уведомить пользователя о начале обработки.
5. Выполнить отклик.
6. Сообщить результат.

Предусмотреть защиту от повторных нажатий и дублирующих Webhook-событий.

## 7. Генерация сопроводительных писем

После выбора вакансии OpenAI API должен генерировать индивидуальное сопроводительное письмо.

Учитывать:

- Описание вакансии.
- Требования работодателя.
- Реальный опыт кандидата.
- Содержимое резюме.
- Язык вакансии.

Требования:

- Краткое, профессиональное письмо.
- Без шаблонных фраз и лишней воды.
- Без выдуманных достижений, технологий или опыта.
- Без завышения уровня английского.
- На русском или английском в зависимости от вакансии.

Сохранять сформированное письмо вместе с записью отклика.

## 8. Автоматическая отправка откликов

Предусмотреть независимые обработчики:

- `EmailApplicationHandler`.
- `LinkedInApplicationHandler`.
- `WebsiteApplicationHandler`.

### Email

Использовать Gmail API.

Алгоритм:

1. Определить подтверждённый email работодателя.
2. Сгенерировать сопроводительное письмо.
3. Прикрепить PDF-резюме.
4. Отправить email.
5. Сохранить результат и идентификатор отправленного сообщения.

Не отправлять письма на предполагаемые или сгенерированные AI адреса.

### LinkedIn

Исследовать доступные официальные механизмы отклика.

Если разрешённая интеграция доступна, реализовать отправку через неё.

Для браузерной автоматизации рассмотреть Playwright.

Автоматизация должна уметь:

- Открывать страницу вакансии.
- Определять доступный способ отклика.
- Заполнять известные поля.
- Загружать PDF-резюме.
- Добавлять сопроводительное письмо, если предусмотрено.
- Отправлять форму.
- Проверять подтверждение отправки.

Учитывать ограничения LinkedIn и других площадок на автоматизированные действия. Не реализовывать обход CAPTCHA, антибот-защиты или ограничений доступа.

Если автоматический отклик недоступен, устанавливать статус `requires_action` и отправлять пользователю ссылку на вакансию.

### Другие сайты

Предусмотреть расширяемую архитектуру для различных форм отклика.

Не считать отклик успешным без подтверждения отправки.

## 9. База данных SQLite

Предусмотреть следующие таблицы.

**vacancies**

- id
- external_id
- source
- company
- title
- description
- requirements
- salary
- location
- remote_type
- url
- match_score
- match_reason
- discovered_at
- timestamps

**applications**

- id
- vacancy_id
- status
- channel
- cover_letter
- external_reference
- error_message
- applied_at
- timestamps

**daily_digests**

- id
- digest_date
- telegram_message_id
- sent_at
- timestamps

**daily_digest_vacancies**

- daily_digest_id
- vacancy_id

Статусы отклика:

- `pending`
- `processing`
- `sent`
- `failed`
- `requires_action`

Добавить уникальные ограничения для защиты от дубликатов.

Для MVP достаточно SQLite. При необходимости в будущем предусмотреть миграцию на PostgreSQL.

## 10. Фоновые задачи

Использовать Laravel Jobs.

Предполагаемые задачи:

- `SearchVacanciesJob`
- `AnalyzeVacanciesJob`
- `SendDailyDigestJob`
- `ProcessApplicationJob`
- `GenerateCoverLetterJob`

Обеспечить идемпотентность операций.

Повторное выполнение Job не должно приводить к повторной отправке резюме.

Если результат внешней отправки неизвестен, не выполнять автоматическую повторную отправку без проверки статуса.

## 11. Планирование

Ежедневный поиск запускать в 09:00 по Москве.

Использовать Laravel Scheduler при наличии подходящего механизма запуска.

При развёртывании в AWS Lambda можно использовать EventBridge Scheduler для непосредственного запуска задачи.

Учесть задержки выполнения, сетевые ошибки и ограничения внешних API.

## 12. Безопасность

- Все API-ключи хранить в переменных окружения или менеджере секретов.
- Ограничить доступ к боту по Telegram User ID.
- Проверять подлинность Telegram Webhook.
- Не хранить пароли LinkedIn в открытом виде.
- Не передавать токены и секреты в OpenAI API.
- Не отправлять резюме без явного выбора вакансии пользователем.
- Логировать результаты отправки.
- Ограничить количество откликов.
- Не допускать повторной отправки на одну вакансию.

## 13. Этапы реализации

**Этап 1 — MVP**

- Создать Laravel 12 проект.
- Настроить SQLite и миграции.
- Подключить Telegram Bot API.
- Реализовать Webhook и inline-кнопки.
- Реализовать тестовый источник вакансий.
- Настроить сохранение вакансий и откликов.

**Этап 2 — поиск и AI**

- Подключить реальные источники вакансий.
- Реализовать фильтрацию и дедупликацию.
- Подключить OpenAI API.
- Реализовать оценку соответствия.
- Настроить ежедневную отправку подборки.

**Этап 3 — автоматические отклики**

- Реализовать генерацию писем.
- Подключить Gmail API.
- Реализовать отправку PDF-резюме.
- Исследовать и реализовать допустимые механизмы откликов через сайты.
- Добавить уведомления об успешных и неуспешных откликах.

**Этап 4 — развёртывание**

- Выбрать инфраструктуру с учётом SQLite и браузерной автоматизации.
- Настроить автономную работу.
- Настроить расписание, очереди, секреты и логирование.
- Проверить работу при выключенном компьютере пользователя.

## 14. Требования к реализации

- Следовать принципам SOLID.
- Использовать Service Layer и Dependency Injection.
- Разделять бизнес-логику и инфраструктурные интеграции.
- Использовать DTO там, где они действительно нужны.
- Не создавать избыточную DDD-архитектуру.
- Предусмотреть тестирование внешних API через mocks/fakes.
- Не добавлять Redis, RabbitMQ или микросервисы без необходимости.
- Предпочитать простые решения, которые легко поддерживать.

## 15. Инструкции для Codex

Не приступай сразу к реализации всего проекта.

Сначала:

1. Проанализируй требования.
2. Предложи минимальную архитектуру Laravel-приложения.
3. Определи технические ограничения и риски.
4. Отдельно оцени возможность автоматического отклика на LinkedIn и другие площадки.
5. Предложи инфраструктуру с минимальными расходами, которая обеспечит автономную работу.
6. Укажи, какие компоненты действительно необходимы для MVP.

После согласования архитектуры начинай реализацию поэтапно.

Не усложняй проект без необходимости. Если требование технически невозможно или ненадёжно, сообщи об этом прямо и предложи альтернативу.
