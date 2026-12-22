# Spectacular project conventions

Spectacular's architecture and style reflect deliberate design work. Extend the application as its author would: prefer elegant, direct solutions that fit the surrounding code. These project-specific choices refine the general Laravel Boost guidance below.

Apply the strict convention-preservation guidance primarily to production code. Agents have much more freedom in tests: choose the structure, naming, helpers, fixtures, assertions, and isolation strategy that make coverage clear and effective. Tests need not imitate the author's style or mirror production architecture; retain the existing test tooling and formatter requirements.

## Before making a change

- Read `CONTRIBUTING.md`, the relevant implementation, its callers, and nearby tests. Find a comparable feature and follow it end to end, including routing, validation, authorization, serialization, frontend state, and UI composition where applicable.
- Make the smallest coherent change that solves the actual problem. Prefer existing Laravel features and project abstractions; introduce an abstraction only when it removes meaningful duplication or expresses a real domain boundary. A short, readable implementation is preferable to a configurable framework for hypothetical future needs.
- Preserve the existing architecture, naming, public contracts, and interaction patterns. Do not introduce a parallel approach or migrate a subsystem as a side effect of a feature. Keep unrelated cleanup, renaming, and formatting out of the diff.
- Where styles vary, follow the file and its closest peers. Do not turn an isolated example into a project-wide rule. Correctness and security defects should be fixed, with any necessary departure from the established approach explained.

## Naming and formatting

- Follow `CONTRIBUTING.md`: use descriptive snake_case variables and state (`project_id`, `is_waiting`), camelCase functions and methods (`setCleanForm`), and the existing class/component naming. Preserve dependency contracts such as `modelValue` and the suite's `test_...` method names. Vue computed state uses snake_case keys as well.
- Use alphabetical ordering where no other order has meaning. Preserve meaningful dependency, lifecycle, display, and route ordering; do not reorder unrelated existing code.
- Let `.editorconfig`, `pint.json`, and `eslint.config.js` govern formatting. PHP uses Pint's `per` preset. JavaScript uses four-space indentation and semicolons. Match surrounding whitespace, quoting, and multiline layout where tooling leaves a choice; do not introduce another formatter or style preset.
- Vue single-file components put `<template>` before a plain `<script>`. Keep component options and their members arranged like sibling components, using alphabetical ordering where appropriate.
- Follow the HTML attribute convention in `CONTRIBUTING.md`: conditional `v-if`/`v-else-if`/`v-else` first, then element-specific attributes, `id`, `class`, booleans, and Vue bindings/events. For multiline opening tags, put the closing `>` or `/>` on the last attribute's line and use a line break to separate the content. Do not reformat unrelated markup to enforce ordering.
- Write comments to explain a non-obvious reason or constraint. Prefer clear names and straightforward code over comments that narrate the implementation.

## Laravel architecture

- Implement domain API operations in resource-grouped `app/Actions` classes using `Lorisleiva\Actions\Concerns\AsAction`. For routed actions, follow the applicable sibling methods: `routes()` declares the endpoint, `authorize()` and `rules()` define request checks, `handle()` performs the operation, and `asController()` adapts the request and response. Keep reusable behavior in `handle()` so HTTP and MCP can share it.
- Actions register their routes through `Actions::registerRoutes()` in `routes/api.php`. Preserve the existing GET-for-reads and POST-for-writes API, including explicit operation paths such as `/edit`, `/delete`, and `/reorder`. Extend the actual neighboring routes rather than replacing them with generated REST resource routes or adding API versioning to an existing unversioned contract.
- Keep validation in action `rules()` arrays where that action owns the operation. Reuse `Authorised` for related-record permissions and `SharesRelation` for relationship boundaries. Authorizing a parent does not make arbitrary submitted child IDs safe. Avoid duplicating action validation in a new Form Request or transport-specific layer.
- Keep collaboration permissions in policies and the existing `Account` permission helpers. Preserve the distinction between inaccessible records returning not found and visible records denying an operation, as well as archived-project restrictions. Reuse these checks in every transport.
- Query with Eloquent relationships and scopes in the existing actions and models. Keep the backend at this level of abstraction; do not add repositories, service layers, DTOs, or interfaces merely to wrap Eloquent or an action.
- Serialize API records through the existing `app/Http/Resources` shapes, and match sibling actions for empty or specialized responses. Load relationships deliberately and use `whenLoaded()` for optional resource relationships. Preserve the data envelope and hydration contracts consumed by the SPA.
- Treat `app/Mcp/Tools` as transport adapters: decode identifiers with the existing request helper, authorize the operation, reuse the corresponding action and its rules where available, and return the established structured response. Follow sibling tool schemas and annotations; keep shared business behavior out of a second MCP-only implementation.

## Models and data contracts

- Keep internal numeric IDs, public Sqids, and revision UUIDs distinct. Use `HasSqid`, `AsSqid`, and the existing decoding middleware/helpers at the appropriate boundary. Public API/MCP IDs are opaque Sqids; JSON exports deliberately use UUIDs. Do not expose raw database IDs or replace internal keys with public identifiers. IDs are never zero.
- Preserve the shared `Revisionable`, `TracksActivity`, and `BroadcastsActivity` mechanisms and model lifecycle hooks. Use model-instance mutations when history, cascades, completion invalidation, or activity propagation depend on events. Do not replace them with bulk updates/deletes or quiet saves that bypass those behaviors.
- Use the existing `$table->revisionable()` schema macro and matching model trait for revisionable entities. Preserve soft deletion and history rather than inventing another audit mechanism.
- Keep multi-record operations atomic with `DB::transaction()` where required, retaining existing locks and authorization rechecks. Preserve weighted ordering and its stable tie-breaker through the shared `WeightedScope`.
- Keep model helpers, relationships, accessors, and scopes in the existing models/traits, following their section structure. Cast declarations already vary between properties and methods; follow the model being changed instead of normalizing all models.
- Preserve domain distinctions: summaries are plain text; descriptions are rich HTML. Actors describe product user roles, not account holders or collaborators. Reuse `RichText` for sanitized display, `FormRichText` for editing, and `Str::escapeMarkdown()` for user-authored names in notification mail.
- Requirement completion is distinct from task completion and depends on activity timestamps; content changes can invalidate it. Reuse existing transition methods/actions instead of assigning a generic completion boolean. Preserve the documented meanings of release (a specification snapshot), revision (individual changes), and version (a moment in time).

## Vue and UI architecture

- The SPA is plain JavaScript, Vue Options API, Vue Router, and Pinia under `resources/js/app`; Blade/Folio serves the surrounding site. Extend each in place. Use `export default` component options; existing `setup()` hooks may support those components. Do not introduce TypeScript, `<script setup>`, Inertia, or a composable-based rewrite as incidental modernization.
- Reuse the frontend `Model` subclasses and shared Pinia `Repository`. Read relationships through model getters, and save API results through the appropriate repository. Preserve object identity and nested hydration; avoid maintaining another independent copy of the same server records in a component or store.
- Make requests through the injected `api` client (`resources/js/app/api.js`) so CSRF, session handling, and errors stay consistent. Follow existing form flows: local `form`, `errors`, and `is_waiting` state; save the response to its repository; show alerts through the alerts store; clear waiting state on completion.
- Reuse `TrackDirty`, `UniqueId`, `KeyboardShortcuts`, and `EditingPresence` where their sibling forms use them. Preserve unsaved-change protection, validation feedback, focus behavior, and editing indicators when extending an editor.
- Compose the existing pages, items, sidepanels, modals, navigation, and layouts. Use the router's named `sidepanel` view and the modal store/manager for those interactions. Reuse `FormInput`, `FormRichText`, `ValidationMessages`, `SpinnerButton`, `IconSet`, and the other shared primitives before building equivalents. Prefer small components and slots over large configurable components.
- Follow the existing Tailwind utilities, theme values, and shared classes in `resources/css` (`btn`, `form-control`, `prose`, etc.). Match adjacent typography, spacing, dark mode, responsive, and print behavior. Extend the existing visual language rather than adding a second component library or styling system.
- Preserve project-locale handling for specification labels and generated story titles through the existing translations and `project.locale`. Follow nearby code for ordinary application copy rather than introducing a new localization scheme.
- Keep live-update synchronization in the existing Echo integration, mixins, and repositories. Preserve the application's ability to work with broadcasting disabled; do not scatter additional subscriptions or refresh loops across components.

## Verification and finishing

- Add or extend meaningful regression tests for changed behavior. Factories and `Tests\Concerns\BuildsApiFixtures` are available to reuse where useful; agents may organize tests and introduce test helpers differently when that improves clarity or coverage. Choose assertions and test boundaries for the behavior being verified, including persisted effects and relevant permission/relationship failures.
- Prioritize readable, reliable tests that detect real regressions over matching neighboring test style. Use the existing frontend test command, `npm run test:live-updates`, when changing live synchronization behavior. Run `npm run lint` and `npm run build` for relevant frontend changes, and the narrowest affected PHP tests plus Pint for PHP changes as required below.
- Re-read the final diff against the closest existing implementation. Remove unnecessary indirection, speculative options, duplicated state, and unrelated churn. Explain what changed, what was verified, and any remaining limitation. The result should read and behave like a natural extension of this project.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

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

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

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
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== folio/core rules ===

# Laravel Folio

- Laravel Folio is a powerful page-based router that simplifies routing in Laravel applications.
- Routes are generated automatically by creating Blade templates in `resources/views/pages`.
- IMPORTANT: Activate 'folio-routing' when working with Folio, pages, routes, route parameters, model binding, middleware, or `resources/views/pages`.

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

- Before finishing, run Pint only on PHP files you created or edited for the current task. Pass each file path explicitly, as in `vendor/bin/pint --format agent app/Models/Project.php tests/Feature/HistoryTest.php`.
- Skip Pint if you changed no PHP files. Do not use `--dirty`, `--test`, directory paths, or a command without file paths.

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
