<p align="center">
  <img src="https://github.com/luminovang/luminova/raw/main/docs/logo.svg" alt="Luminova PHP Framework" width="100%">
</p>

<p align="center">
  <strong>PHP Luminova Framework</strong>
  <br>
  A fast and lightweight PHP Framework.
</p>

[![Author](https://img.shields.io/badge/author-@peterchig-blue.svg)](https://instagram.com/peterchig)
![PHP 8.0+](https://img.shields.io/badge/php-min%208.0.0-red.svg)
[![Source Code](https://img.shields.io/badge/source-luminovang/framework-blue.svg)](https://github.com/luminovang/framework)
[![Framework Latest Version](https://img.shields.io/github/tag/luminovang/framework.svg)](https://github.com/luminovang/framework/releases)
[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg)](https://github.com/luminovang/framework/blob/master/LICENSE)
[![Total Downloads](https://img.shields.io/packagist/dt/luminovang/framework.svg)](https://packagist.org/search/?tags=php%20luminova)
![Endpoint Badge](https://img.shields.io/endpoint?url=https%3A%2F%2Fluminova.ng%2Fdownloads)

# Overview

Luminova is a modular PHP framework for web applications, APIs, and command-line tools. This repository contains the core Composer package, `luminovang/framework`. The [application scaffold](https://github.com/luminovang/luminova) provides a ready-to-run project with configuration, web and CLI entry points, and application examples.


### Requirements  

The package requires PHP 8.1 or later and the `json` and `mbstring` extensions. See [System Requirements](https://luminova.ng/docs/3.9.5/introduction/requirements) for dependencies needed by specific drivers and integrations.


---

## Installation

### Install via Composer Package

```bash
composer create-project luminovang/luminova my-project
```

This installs the scaffold, framework classes and helpers. 

### Start a new application

Use the scaffold to create a complete Luminova application.

```bash
composer create-project luminovang/luminova my-project
cd my-project
php novakit server
```

Open the URL printed by Novakit. See [Installation and Setup](https://luminova.ng/docs/0.0.0/introduction/installation) for local development and web server configuration.

---

## Framework features

- MVC and HMVC application structure, with attribute-based and method-based routing for HTTP and CLI.
- Database query building, models, migrations, and seed data, with PDO and MySQLi drivers.
- Native PHP views and optional Twig and Smarty integrations.
- HTTP clients, request validation, sessions, encryption, and file handling.
- File, Memcached, and Redis caching, database-backed task queues, and filesystem task scheduling.
- Promise and Fiber utilities, localization, email, notifications, and SEO tooling.

---

## Documentation Reference

- [API reference](https://luminova.ng/docs/0.0.0/introduction/api-reference)
- [Full Changelog](https://luminova.ng/docs/0.0.0/docs/changelog)

## Contributing

Report framework issues through [GitHub Issues](https://github.com/luminovang/framework/issues). Include the framework and PHP versions, the relevant driver or integration, and a minimal reproduction. For pull requests, install development dependencies with `composer install` and run `composer analyse` or `composer check` as appropriate for the change.

Send starter-project changes to the [application scaffold](https://github.com/luminovang/luminova) and documentation changes to the [documentation repository](https://github.com/luminovang/documentation).

## License

Luminova is released under the [MIT License](LICENSE).