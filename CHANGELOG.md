# Change Log - Mission Control
All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).
----

## [v3.6.1] - 2026-12-30

### Build
- bump nesbot/carbon constraint to ^3.17.0

### Docs
- update CI badge to workflow file

## [v3.6.0] - 2026-12-30

### Feature
- add timeouts, deferral, and improved JS reporting
- support macOS CPU and require project key
- add redaction and source control options

### Ci
- expand test matrix, add static analysis and docs

### Test
- add delivery, performance, and standalone tests
- migrate Notify and Stats tests to Orchestra Testbench

### Refactor
- centralize reporting and harden rendering

### Build
- add illuminate/http and phpstan, remove traffic

### Fix
- escape endpoint values in rendered script
- require patched carbon, guzzle and illuminate releases

## [v3.5.1] - 2026-12-23

### Fix
- require patched pint and phpunit releases

### Ci
- drop PHP 8.2 and 8.3 from test matrix

## [v3.5.0] - 2026-11-02

### Chore!
- require PHP >=8.3 and update dependencies

## [v3.4.0] - 2026-04-07

### Feature

> **Compatibility:** this release raised the minimum PHP version, which should have been a major release. Composer keeps applications on older versions of PHP at an earlier release. From now on, dropping support for a PHP or Laravel version will only happen in a major release.

### Chore
- version updates

## [v3.3.3] - 2025-05-12

### Fix
- proper support for latest carbon

## [v3.3.2] - 2025-05-09

### Chore
- support Laravel 12

## [v3.3.1] - 2025-01-30

### Fixed
- Issue with logs

## [v3.3.0] - 2025-01-28

### Added
- Queue measuring mostly for Laravel

## [v3.2.0] - 2024-03-12

### Added
- Support for Laravel 11

## [v3.1.0] - 2024-03-12

### Added
- Support for Laravel 11

## [v3.0.7] - 2024-01-08

### Fixed
- Issue with irratic CPU measuring

## [v3.0.6] - 2024-01-03

### Fixed
- Issue with CPU spikes

## [v3.0.5] - 2023-11-24

### Changed
- Less spam of bad connections

## [v3.0.4] - 2023-11-02

### Changed
- Added retry options

## [v3.0.3] - 2023-04-19

### Fixed
- Isssue with performance timing

## [v3.0.2] - 2023-04-19

### Fixed
- Better responses

## [v3.0.1] - 2023-04-02

### Fixed
- Issue with needing threat info

## [v3.0.0] - 2023-04-02

### Added
- New security service tracking

### Fixed
- Minor issue with performance

## [v2.12.0] - 2023-03-06

### Changed
- Improved CPU accuracy - even moreso

## [v2.11.0] - 2023-03-06

### Changed
- Improved CPU accuracy - again

## [v2.10.0] - 2023-03-06

### Changed
- Improved CPU accuracy

## [v2.9.0] - 2023-03-06

### Changed
- The way CPU is measured - one last time

## [v2.8.0] - 2023-03-06

### Changed
- The way CPU is measured - again

## [v2.7.0] - 2023-03-05

### Changed
- The way CPU is measured

## [v2.6.1] - 2023-03-04

### Fixed
- Issue with constructor

## [v2.6.0] - 2023-03-04

### Changed
- Enabling other PHP versions

## [v2.5.0] - 2023-03-04

### Changed
- Switched to the Laravel HTTP Facade

## [v2.4.0] - 2023-03-04

### Added
- New Stats and Dependency logging

### Changed
- Small improvements

## [v2.3.0] - 2021-09-20

### Added
- Tracking headers and exception file contents

## [v2.2.0] - 2021-04-29

### Added
- Ability to set custom domain

## [v2.1.2] - 2021-04-15

### Fixed
- Issue with improper key

## [v2.1.1] - 2021-04-15

### Fixed
- Issue with missing key

## [v2.1.0] - 2021-04-15

### Changed
- Message is more optional than tag

## [v2.0.0] - 2021-03-24

### Changed
- Removed webhoook
- New notify service
- tokens and keys required
- General improvements

## [v1.0.13] - 2019-03-29

### Added
- Allowed Carbon to be version 2.x as well

## [v1.0.12] - 2019-03-19

### Added
- forced updated of log parser

## [v1.0.11] - 2018-09-20

### Fixed
- Issue with free space percentage

## [v1.0.10] - 2018-09-12

### Changed
- Analyze performance more in the moment

## [v1.0.9] - 2018-09-06

### Fixed
- Improved the error reporting of missing access logs

## [v1.0.8] - 2018-08-29

### Fixed
- Issue with error catching in constructor

## [v1.0.7] - 2018-08-28

### Fixed
- Corrected issue with summing data sent to invalid requests

## [v1.0.6] - 2018-08-28

### Fixed
- Removed tracking of Mission Control agent

## [v1.0.5] - 2018-08-28

### Fixed
- Issue with Carbon version

## [v1.0.4] - 2018-08-24

### Changed
- Better practises for PerformanceAnalyzer

### Fixed
- Bin file naming

## [v1.0.3] - 2018-08-24

### Changed
- Improved error catching
- Extended performance measurement

## [v1.0.2] - 2018-08-24

### Added
- Better exceptions for missing tokens

### Changed
- Modified error logging

## [v1.0.1] - 2018-08-24

### Fixed
- Issue with static method
- Tests assuming method as objective

## [v1.0.0] - 2018-08-23

### Added
- Initail release of package
