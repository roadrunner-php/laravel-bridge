# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog][keepachangelog] and this project adheres to [Semantic Versioning][semver].

### Added

- gRPC client support
- Added support to set queue options globally or per job [#158]
- Add PSR-3 compatible logging with RoadRunner integration

## Unreleased

### Added

- Laravel 13 support

### Fixed

- `RoadRunnerQueue::push()` and `later()` may return `null` when Laravel defers job dispatch until the database transaction commits.
- Check pipeline stats on message push [#147]
- Edit the $ttl calculation for the RoadRunnerStore, the time calculation takes place inside the spiral/roadrunner-kv package
- Tasks were stuck in case of an error, the "release" method did not return them to the queue.
- The "calculateBackoff" method incorrectly took the index "$job->attempts()"
- The "withHeader" method of the "\Spiral\RoadRunner\Jobs\Task\WritableHeadersInterface" interface expects the type "string|iterable", "int" is passed
- Fixed the `$ttl` in the `increment` method
- The `forever` method passed `$seconds` as 0, `Spiral\RoadRunner\KeyValue` summed `timestamp + 0`, and `forever` was not `forever`
- When using `prefix`, the `many` method returns values with `prefix`
- The `Spiral\RoadRunner\KeyValue\Cache` class will set the value regardless of whether it exists or not - it always resolves the lock, you need to check for the existence of the key using the `has` method

[#147]:https://github.com/roadrunner-php/laravel-bridge/issues/147

## [6.10.0](https://github.com/roadrunner-php/laravel-bridge/compare/6.9.1...6.10.0) (2026-12-18)


### Features

* **temporal:** accept arrays in temporal.clients ([#232](https://github.com/roadrunner-php/laravel-bridge/issues/232)) ([c17434d](https://github.com/roadrunner-php/laravel-bridge/commit/c17434d421fd0bde3f222af97cf06640d3d37d61)), refs [#231](https://github.com/roadrunner-php/laravel-bridge/issues/231)

## [6.9.1](https://github.com/roadrunner-php/laravel-bridge/compare/6.9.0...6.9.1) (2026-12-16)


### Bug Fixes

* **cache:** keep a lock without a timeout until it is released ([#220](https://github.com/roadrunner-php/laravel-bridge/issues/220)) ([f1029ac](https://github.com/roadrunner-php/laravel-bridge/commit/f1029acc98401d9ec617a31c4ce4ce428be9304a))
* load the cache store and the queue on Laravel 12 ([#218](https://github.com/roadrunner-php/laravel-bridge/issues/218)) ([db4750f](https://github.com/roadrunner-php/laravel-bridge/commit/db4750f85dfde16ece69fbe69f8699f2aa2996a4))
* **queue:** count job attempts from one ([#221](https://github.com/roadrunner-php/laravel-bridge/issues/221)) ([5d4df9a](https://github.com/roadrunner-php/laravel-bridge/commit/5d4df9a68f4d83bc6c18b2598eb3c5c9276a1891))
* **queue:** report a job exception once ([#222](https://github.com/roadrunner-php/laravel-bridge/issues/222)) ([bac2877](https://github.com/roadrunner-php/laravel-bridge/commit/bac28777bb400fec590d299a79ca40dfdd50f131))
* **queue:** respect the after_commit option of the connection ([#226](https://github.com/roadrunner-php/laravel-bridge/issues/226)) ([e44c738](https://github.com/roadrunner-php/laravel-bridge/commit/e44c73811b2749a5be32ec619f22878b9ffca7ba))
* **queue:** treat a negative delay of later() as no delay ([#230](https://github.com/roadrunner-php/laravel-bridge/issues/230)) ([19010ab](https://github.com/roadrunner-php/laravel-bridge/commit/19010ab266595f22f00e0559e7413945e288ef1c))


### Documentation

* refresh README badges and fix outdated examples ([#214](https://github.com/roadrunner-php/laravel-bridge/issues/214)) ([f5f0b15](https://github.com/roadrunner-php/laravel-bridge/commit/f5f0b1532c50715b1a861b60f1367ecac3b8a159))
* remove the Documentation badge from the README ([#223](https://github.com/roadrunner-php/laravel-bridge/issues/223)) ([e0bf2be](https://github.com/roadrunner-php/laravel-bridge/commit/e0bf2be2483bc0b999def36cd5badef78baf98f9))


### Dependencies

* require app-logger 2.0 ([#210](https://github.com/roadrunner-php/laravel-bridge/issues/210)) ([b321be5](https://github.com/roadrunner-php/laravel-bridge/commit/b321be5a338e0a407e2a3951c77326a28a55a95c))


### Code Refactoring

* fix ignored PHPStan errors ([#225](https://github.com/roadrunner-php/laravel-bridge/issues/225)) ([3302afe](https://github.com/roadrunner-php/laravel-bridge/commit/3302afe3201d08fd1f41166c34ec337626814bc8))

## [6.9.0](https://github.com/roadrunner-php/laravel-bridge/compare/6.8.0...6.9.0) (2026-12-05)


### Features

* dispatch OperationReleased after each request, task, gRPC call and Temporal activity ([99f6d2d](https://github.com/roadrunner-php/laravel-bridge/commit/99f6d2dd39b43a234b449ed353544e55334222ec))


### Bug Fixes

* restore the base application when Octane request handling fails ([3a47ff4](https://github.com/roadrunner-php/laravel-bridge/commit/3a47ff40ff1bd4de851257868e5520c74ec5bffa))
* set boot request in OctaneWorker::boot() ([4d8fcdf](https://github.com/roadrunner-php/laravel-bridge/commit/4d8fcdfe59e34cf30d9b7dc41e7c1151c76d9bfc))
* **temporal:** keep the activity exception when worker error listeners run ([9c3846c](https://github.com/roadrunner-php/laravel-bridge/commit/9c3846c8aa940d7d57fabd7cccc1c93a3a416eb0))

## [6.8.0](https://github.com/roadrunner-php/laravel-bridge/compare/6.7.0...6.8.0) (2026-11-21)


### Features

* **temporal:** let workers registry use any configured worker factory ([0b35221](https://github.com/roadrunner-php/laravel-bridge/commit/0b352212aeed23d9c6fb0cb9f8991e038901fa58))


### Bug Fixes

* **temporal:** do not add HandleActivityInterceptor again when it is listed in interceptors ([6371ad7](https://github.com/roadrunner-php/laravel-bridge/commit/6371ad781423b360c846b2f8f3f6eab6ba906c8a))
* **temporal:** preserve interceptors and configured worker options ([cb8eb05](https://github.com/roadrunner-php/laravel-bridge/commit/cb8eb053ceed415c1142e27e537242d6702b6a59)), closes [#204](https://github.com/roadrunner-php/laravel-bridge/issues/204)


### Performance Improvements

* **temporal:** boot the Octane worker once per application ([6371ad7](https://github.com/roadrunner-php/laravel-bridge/commit/6371ad781423b360c846b2f8f3f6eab6ba906c8a))

## [6.7.0](https://github.com/roadrunner-php/laravel-bridge/compare/6.6.2...6.7.0) (2026-10-23)


### Features

* support RoadRunner v3 ([#178](https://github.com/roadrunner-php/laravel-bridge/issues/178)) ([5879f27](https://github.com/roadrunner-php/laravel-bridge/commit/5879f2765e370e20c29252ceaa1d4f163e5243b4))

## [6.6.2](https://github.com/roadrunner-php/laravel-bridge/compare/6.6.1...6.6.2) (2026-10-09)


### Bug Fixes

* **cache:** keep the remaining TTL on increment and decrement ([#194](https://github.com/roadrunner-php/laravel-bridge/issues/194)) ([9c1d017](https://github.com/roadrunner-php/laravel-bridge/commit/9c1d017a24c051baf76b2bab53f34213dffa3577)), closes [#189](https://github.com/roadrunner-php/laravel-bridge/issues/189)
* convert release() delay to seconds in RoadRunnerJob ([#199](https://github.com/roadrunner-php/laravel-bridge/issues/199)) ([368b84c](https://github.com/roadrunner-php/laravel-bridge/commit/368b84ce5ad273de4319fe1987dccf5e0b75a0f7)), closes [#198](https://github.com/roadrunner-php/laravel-bridge/issues/198)
* fall back to 10 max tries when WorkerOptions::$maxTries is null ([#190](https://github.com/roadrunner-php/laravel-bridge/issues/190)) ([0cfbd81](https://github.com/roadrunner-php/laravel-bridge/commit/0cfbd81b73466c873e345a1fde993208ef74774b))
* handle failing RoadRunnerJob without an exception ([#201](https://github.com/roadrunner-php/laravel-bridge/issues/201)) ([ea28ced](https://github.com/roadrunner-php/laravel-bridge/commit/ea28ced606a8f4812088ac266c3bd93586c6dc37)), closes [#200](https://github.com/roadrunner-php/laravel-bridge/issues/200)
* honour an array WorkerOptions::$backoff when releasing a failed job ([#197](https://github.com/roadrunner-php/laravel-bridge/issues/197)) ([4d8cc17](https://github.com/roadrunner-php/laravel-bridge/commit/4d8cc1758f12e62ab1f44ffc501acc8308e89efc))
* **temporal:** rethrow exceptions from failed activities ([#195](https://github.com/roadrunner-php/laravel-bridge/issues/195)) ([dde6fc3](https://github.com/roadrunner-php/laravel-bridge/commit/dde6fc3a39c158813c44f568bfcb694c63e4a0ba)), closes [#193](https://github.com/roadrunner-php/laravel-bridge/issues/193)
* tolerate non-object task payloads in RoadRunnerJob ([#192](https://github.com/roadrunner-php/laravel-bridge/issues/192)) ([e06440e](https://github.com/roadrunner-php/laravel-bridge/commit/e06440ef6440db7e79e51c9e2dcf1db8a4b34d3d)), closes [#191](https://github.com/roadrunner-php/laravel-bridge/issues/191)


### Documentation

* refresh README header, installation and outdated examples ([#181](https://github.com/roadrunner-php/laravel-bridge/issues/181)) ([09c5f0f](https://github.com/roadrunner-php/laravel-bridge/commit/09c5f0fc7e16676fe157a67eb67f6aabf7c2916d))
* remove Documentation badge from README header ([654f99b](https://github.com/roadrunner-php/laravel-bridge/commit/654f99bea129bedc090c1a9e586873e8f98e0376))


### Code Refactoring

* pass PHPStan at level max ([#196](https://github.com/roadrunner-php/laravel-bridge/issues/196)) ([836264c](https://github.com/roadrunner-php/laravel-bridge/commit/836264cb674300f00a367faf13e6d7ab41562a51))

## v5.12.0

### Added

- Method `setPrefix` on the `\Spiral\RoadRunnerLaravel\Cache\RoadRunnerStore` class
- Support for `v3.x` of `spiral/roadrunner-http` package [#125]

[#125]:https://github.com/roadrunner-php/laravel-bridge/issues/125

## v5.11.1

### Fixed

- Strings interpolation for PHP 8.2 [#114]

[#114]:https://github.com/roadrunner-php/laravel-bridge/issues/114

## v5.11.0

### Added

- Listener `FlushDatabaseQueryDurationListener` [#112]
- Listener `RebindPaginatorListener` [#112]

### Changed

- Methods invoking in listeners replaced with normal function calls [#112]

[#112]:https://github.com/roadrunner-php/laravel-bridge/pull/112

## v5.10.0

### Added

- Laravel 10 support [#111]

### Changed

- Minimal required PHP version now is `8.0` [#111]
- Minimal required Laravel version now is `9.33` [#111]

[#111]:https://github.com/roadrunner-php/laravel-bridge/pull/111

## v5.9.0

### Added

- Integration with [spatie/laravel-ignition](https://github.com/spatie/laravel-ignition) is supported now [#88]
- Defining of environment variable `APP_RUNNING_IN_CONSOLE` in the worker "binary" file (it is required for the correct [`Application::runningInConsole`](https://bit.ly/3GPJTNL) method working) [#88]

### Fixed

- CLI running mode detection [#88]

[#88]:https://github.com/roadrunner-php/laravel-bridge/pull/88

## v5.8.0

### Added

- Listener `CleanupUploadedFilesListener` for removing temporary files which were created during uploading _(must be enabled manually for the `AfterLoopIterationEvent` event)_ [#84]

[#84]:https://github.com/roadrunner-php/laravel-bridge/issues/84

## v5.7.0

### Added

- Laravel 9 support [#78]
- Listener `FlushStrCacheListener` for flushing `Str` cache between requests [#86]

### Removed

- Laravel 6 and 7 is no longer supported [#78]

[#78]:https://github.com/roadrunner-php/laravel-bridge/pull/78
[#86]:https://github.com/roadrunner-php/laravel-bridge/pull/86

## v5.6.0

### Added

- Give the current App instance to `FilesystemManager` (listener `RebindFilesystemManagerListener`) [#77]
- Monolog state resetting between requests (listener `FlushMonologStateListener`) [#77]

[#77]:https://github.com/roadrunner-php/laravel-bridge/pull/77

## v5.5.0

### Added

- Listener `FlushTranslatorCacheListener` for memory leak fixing on `Translator` implementation [#70]
- Integration with [Livewire](https://github.com/livewire/livewire) is supported now [#71]

[#70]:https://github.com/roadrunner-php/laravel-bridge/pull/70
[#71]:https://github.com/roadrunner-php/laravel-bridge/pull/71

## v5.4.0

### Added

- Listener `FlushDatabaseQueryLogListener` for cleaning up database query log [#67]

[#67]:https://github.com/roadrunner-php/laravel-bridge/pull/67

## v5.3.0

### Added

- Possibility to use different classes of workers for different worker modes [#65]
- Integration with [Ziggy](https://github.com/tighten/ziggy) is supported now [#64]

### Changed

- Listeners (resetters) for the 3rd party packages are enabled by default

[#64]:https://github.com/roadrunner-php/laravel-bridge/issues/64
[#65]:https://github.com/roadrunner-php/laravel-bridge/issues/65

## v5.2.2

### Changed

- Resolve listener components when needed [#58]

[#58]:https://github.com/roadrunner-php/laravel-bridge/issues/58

## v5.2.1

### Fixed

- Dumper middleware could not dump a large set of responses (such as `Illuminate\Http\JsonResponse`)

## v5.2.0

### Added

- Integration with [Laravel Telescope](https://github.com/laravel/telescope/) is supported now (just enable `SetupTelescopeListener` for `BeforeLoopStartedEvent`) [#53]

[#53]:https://github.com/roadrunner-php/laravel-bridge/issues/53

## v5.1.0

### Added

- Listener `FlushLogContextListener` for the logger context flushing [#51]

[#51]:https://github.com/roadrunner-php/laravel-bridge/pull/51

## v5.0.2

### Fixed

- Dumper CLI mode detection [#47]

[#47]:https://github.com/roadrunner-php/laravel-bridge/pull/47

## v5.0.1

### Fixed

- Symfony uploaded file moving (`FixSymfonyFileMovingListener` was added for this) [#43]

[#43]:https://github.com/roadrunner-php/laravel-bridge/issues/43

## v5.0.0

### Added

- Listener `RebindDatabaseSessionHandlerListener` for the database session driver container rebinding [[octane#300](https://github.com/laravel/octane/issues/300)]
- Listener `WarmInstancesListener` for instances pre-resolving

### Changed

- Most important configuration values (such as event listeners) now defined in `Spiral\RoadRunnerLaravel\Defaults` class and used by the package configuration file (in the future, you will not need to update your config file manually when new "core" listeners will be added)
- Dependency `laminas/laminas-diactoros` replaced with [`nyholm/psr7`](https://github.com/Nyholm/psr7) (lightweight PSR-7 implementation, strict and fast)
- Config option `pre_resolving` replaced with `warm`
- Config option `clear_instances` replaced with `clear`
- Worker code refactored

## v4.1.0

### Added

- Possibility to "dump" (using [Symfony VarDumper](https://github.com/symfony/var-dumper)) any variables in HTTP context (just call `\rr\dump(...)` or `\rr\dd(...)` instead `dump(...)` or `dd(...)` in your code)
- Function `\rr\worker()` for easy access to the RoadRunner PSR worker instance (available only in HTTP context, of course)
- Listener `FlushArrayCacheListener` for flushing `array`-based cache storages
- Listener `FlushAuthenticationStateListener` for authentication state flushing
- Listener `RebindAuthorizationGateListener` for the authorization gate container rebinding
- Listener `RebindBroadcastManagerListener` for the broadcast manager container rebinding
- Listener `RebindDatabaseManagerListener` for the database manager container rebinding
- Listener `RebindMailManagerListener` for the mail manager container rebinding and resolved mailer instances clearing
- Listener `RebindNotificationChannelManagerListener` for the notification channel manager container rebinding and resolved driver instances clearing
- Listener `RebindPipelineHubListener` for the pipeline hub container rebinding
- Listener `RebindQueueManagerListener` for the queue manager container rebinding
- Listener `RebindValidationFactoryListener` for the validator container rebinding
- Listener `ResetDatabaseRecordModificationStateListener` for resetting the database record modification state
- Listener `ResetLocaleStateListener` for the translator locale resetting
- Integration with [inertiajs](https://inertiajs.com/) (package [inertiajs/inertia-laravel](https://github.com/inertiajs/inertia-laravel)) is supported now (just enable `ResetInertiaListener` for `BeforeLoopIterationEvent`)
- Integration with [Laravel Scout](https://laravel.com/docs/master/scout/) is supported now (just enable `ResetLaravelScoutListener` for `BeforeLoopIterationEvent`)
- Integration with [Laravel Socialite](https://github.com/laravel/socialite/) is supported now (just enable `ResetLaravelSocialiteListener` for `BeforeLoopIterationEvent`)

### Changed

- Listeners `RebindHttpKernelListener`, `RebindRouterListener`, `RebindViewListener` and `UnqueueCookiesListener` improved

## v4.0.1

### Fixed

- Termination request handling (safe loop breaking)

## v4.0.0

### Added

- Package "binary" file allows using next options:
  - `laravel-path` for Laravel application base path changing
  - `relay-dsn` for RR relay changing (you can set `tcp://localhost:6001`, `unix:///tmp/rpc.sock` and others; `pipes` is used by default)
  - `refresh-app` for application instance refreshing on each incoming HTTP request (instead `APP_REFRESH` env variable)
- Possibility to use unix socket or TCP port as a relay to communicate with RoadRunner
- `Spiral\RoadRunnerLaravel\WorkerOptionsInterface` that describes worker starting options
- Feature tests (`phpunit`) that uses real RR server running

### Changed

- Minimal required PHP version now is `7.4`
- Dependency `spiral/roadrunner` (`~1.8`) changed with `spiral/roadrunner-worker` and `spiral/roadrunner-http` (`^2.0`)
- RR worker instance binding for DI from `Spiral\RoadRunner\PSR7Client` to `Spiral\RoadRunner\Http\PSR7Worker`
- `Spiral\RoadRunnerLaravel\WorkerInterface::start` accepts `Spiral\RoadRunnerLaravel\WorkerOptionsInterface` now

### Removed

- RR config file (`.rr.yaml`) publishing using `artisan vendor:publish` command
- Listener `Spiral\RoadRunnerLaravel\Listeners\ResetDbConnectionsListener`

## v3.7.0

### Added

- Support PHP `8.x`

### Changed

- Composer `2.x` is supported now
- Minimal required PHP version now is `7.3` (`7.2` security support ended January 1st, 2021)
- Dev-dependency `mockery/mockery` minimal required version changed from `^1.3.1` to `^1.3.2`
- Dev-dependency `phpstan/phpstan` minimal required version changed from `~0.12` to `~0.12.34`

### Removed

- Code-style checking and fixing for local development (packages `spiral/code-style` and `friendsofphp/php-cs-fixer` does not supports PHP `8.x`), but using GitHub this actions still running

## v3.6.0

### Changed

- Laravel `8.x` is supported now
- Minimal Laravel version now is `6.0` (Laravel `5.5` LTS got last security update August 30th, 2020)
- Minimal `spiral/roadrunner` package version now is `1.8`

## v3.5.0

### Added

- Listener `EnableHttpMethodParameterOverrideListener` for forced support of `_method` request parameter (for determining the intended HTTP method) [#9]

### Changed

- Listener `EnableHttpMethodParameterOverrideListener` is enabled by default in the configuration file [#9]

### Fixed

- Sending any form data with a `DELETE` or `PUT` method (the application ignored the hidden field `_method` and as a result the action necessary for the form did not occur) [#9]

[#9]:https://github.com/roadrunner-php/laravel-bridge/pull/9

## v3.4.0

### Added

- Source code style checking using `spiral/code-style` package [#3]

### Changed

- Minimal required PHP version now is `7.2` [#3]

[#3]:https://github.com/roadrunner-php/laravel-bridge/issues/3

## v3.3.0

### Added

- Event `LoopErrorOccurredEvent` (triggered on request processing exception)
- Listener `SendExceptionToStderrListener` for direct exception sending (as a string) into `stderr`
- Listener `StopWorkerListener` for worker stopping

### Changed

- Default package configuration includes `LoopErrorOccurredEvent` event listeners: `SendExceptionToStderrListener` and `StopWorkerListener` [#42]
- When "debug mode" (`app.debug`) is **not** enabled - client will get only `Internal server error` string instead exception with stacktrace [#42]

### Fixed

- Double response sending on request processing error (calling `$psr7_client->respond` and `$psr7_client->getWorker()->error` after that)

[#42]:https://github.com/avto-dev/roadrunner-laravel/issues/42

[keepachangelog]:https://keepachangelog.com/en/1.0.0/
[semver]:https://semver.org/spec/v2.0.0.html
