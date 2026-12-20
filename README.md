Sclable XML Lint
================

A php tool to lint and validate xml files from the commandline.

[![CI](https://github.com/sclable/xml-lint/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sclable/xml-lint/actions/workflows/ci.yml) [![Latest Stable Version](https://poser.pugx.org/sclable/xml-lint/v)](//packagist.org/packages/sclable/xml-lint) [![Total Downloads](https://poser.pugx.org/sclable/xml-lint/downloads)](//packagist.org/packages/sclable/xml-lint) [![License](https://poser.pugx.org/sclable/xml-lint/license)](//packagist.org/packages/sclable/xml-lint)

XML Lint checks the syntax of any xml files and validates the file against the XSD schema defined in the file.

Requirements
------------

* PHP 8.2 or newer with the `dom` and `libxml` extensions
* symfony/console and symfony/finder 7.4 or 8.1+

Usage
-----

### Installation with Composer

    composer require --dev sclable/xml-lint

### Download the PHAR

Every release has a self-contained `xml-lint.phar` attached. It needs PHP 8.2 or later with
the `dom` and `libxml` extensions, but no Composer:

    curl -LO https://github.com/sclable/xml-lint/releases/latest/download/xml-lint.phar
    php xml-lint.phar path/to/file.xml

### Command Line Usage

To lint a single xml file:

    vendor/bin/xml-lint path/to/file.xml

To lint a directory and all its subdirectories:

    vendor/bin/xml-lint path/to/dir

Several files and directories can be given at once; a file found twice is linted once:

    vendor/bin/xml-lint config/ src/Resources/config/ phpunit.xml.dist

The tool is installed as `vendor/bin/xml-lint` and `vendor/bin/xmllint`. Both do the same.
`xmllint` is also the name of the libxml2 command line tool (`/usr/bin/xmllint`), so if
`vendor/bin` is on your `PATH`, use `xml-lint` to avoid mixing them up.

#### Help

    vendor/bin/xml-lint --help

#### Options

* `-r`, `--recursive[=yes|no]` scan subdirectories (default). Use `-r 0`, `-r false`, `-r no` or `-r off` to lint only the top directory
* `-e`, `--exclude=dir1,dir2` skip directories, by name or by path relative to the given directory
* `-p`, `--pattern=*.xml,*.svg` only lint files that match one of the patterns (default: `*.xml` and `*.xml.dist`)
* `-s`, `--skip-xsd` only check the syntax, don't validate against the XSD schema
* `--catalog=FILE` map schema locations to files with an XML catalog, can be repeated (see below)
* `--format=txt|json|checkstyle|junit|github` the output format (see below)
* `-v` show each file name and its result
* `-q` only show errors
* `--silent` show nothing, only set the exit code

`-r`, `-e` and `-p` only apply to directories.

#### XSD validation

A file is validated when its root element points to a schema with
`xsi:noNamespaceSchemaLocation` or `xsi:schemaLocation`. `xsi:schemaLocation` can list
several namespace and schema pairs, all of them are used:

```xml
<container xmlns="http://symfony.com/schema/dic/services"
           xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
           xmlns:framework="http://symfony.com/schema/dic/symfony"
           xsi:schemaLocation="http://symfony.com/schema/dic/services https://symfony.com/schema/dic/services/services-1.0.xsd
                               http://symfony.com/schema/dic/symfony https://symfony.com/schema/dic/symfony/symfony-1.0.xsd">
```

Relative schema paths are resolved against the xml file, then against the working directory.
Remote schemas are downloaded once per run. Files without a schema are only checked for
well-formedness.

#### XML catalogs

Some projects use schema locations that are no file or URL, like Magento's
`urn:magento:framework:ObjectManager/etc/config.xsd`. An
[OASIS XML catalog](https://www.oasis-open.org/committees/download.php/14809/xml-catalogs.html)
maps them to files, also for the includes and imports inside the schemas:

```xml
<catalog xmlns="urn:oasis:names:tc:entity:xmlns:xml:catalog">
    <system systemId="urn:magento:module:Magento_Store:etc/config.xsd" uri="../vendor/magento/module-store/etc/config.xsd"/>
    <rewriteSystem systemIdStartString="urn:magento:framework:" rewritePrefix="../vendor/magento/framework/"/>
</catalog>
```

```shell
vendor/bin/xml-lint --catalog=.vscode/urn-catalog.xml app/code
```

Magento creates such a catalog with `bin/magento dev:urn-catalog:generate --ide=vscode .vscode/urn-catalog.xml`.

The `system`, `uri`, `rewriteSystem` and `rewriteURI` entries are supported, also inside
`group`. Relative paths are relative to the catalog file, or to its `xml:base`. The first
matching entry wins; for the rewrite entries, the longest matching start string wins.

#### Output formats

* `txt` the progress, the errors and a summary. The default outside GitHub Actions.
* `github` the same as `txt`, plus an error annotation for each problem, so GitHub shows
  them in the pull request. The default inside GitHub Actions.
* `json`, `checkstyle` and `junit` write only the report to standard output, without the
  version, progress and summary, so it can be piped or saved:

```shell
vendor/bin/xml-lint --format=checkstyle config/ > checkstyle.xml
```

JSON has one entry per file, with `line`, `column` and the libxml `code` as separate
fields (`null` when unknown):

```json
[
    {
        "file": "config/broken.xml",
        "valid": false,
        "messages": [
            {
                "line": 5,
                "column": 11,
                "code": 76,
                "message": "Opening and ending tag mismatch: baz line 4 and bar"
            }
        ]
    }
]
```

Checkstyle lists each problem under its file, with the line and column. JUnit has one test
case per file and one failure with all problems of that file. The format doesn't change the
exit code. `-q` keeps the reports and annotations, `--silent` hides them too.

#### Exit codes

* `0` all files are valid
* `1` at least one file has problems, or the arguments are invalid

### Public API

The command line (options, arguments and exit codes) is the public API and follows
[semantic versioning](https://semver.org/). The PHP classes are internal and can change
in any release.

Development
-----------

### Install

```shell
composer install
composer install --working-dir=tools/php-cs-fixer
composer install --working-dir=tools/phpstan
composer install --working-dir=tools/box
```

### Build the PHAR

```shell
composer phar
```

This writes `build/xml-lint.phar` with the dependencies from `vendor/`. Run
`composer install --no-dev` first, on the oldest PHP version the PHAR should run on.

### Code style

```shell
# check
composer cs

# fix
composer cs:fix
```

### Static analysis

```shell
composer phpstan
```

### Run tests

```shell
# all tests
composer test

# unit tests (PHPUnit)
composer test:unit

# functional tests (Behat)
composer test:functional
```

Using docker:

```shell
# Example
docker build -t xml-lint:php-8.4 --build-arg=PHP_VERSION="8.4" .

# PHP_VERSION: choose between 8.2, 8.3, 8.4, 8.5 and 8.6 (default: 8.4)
docker build -t xml-lint:php-8.2 --build-arg=PHP_VERSION="8.2" .
docker build -t xml-lint:php-8.3 --build-arg=PHP_VERSION="8.3" .
docker build -t xml-lint:php-8.4 --build-arg=PHP_VERSION="8.4" .
docker build -t xml-lint:php-8.5 --build-arg=PHP_VERSION="8.5" .
docker build -t xml-lint:php-8.6 --build-arg=PHP_VERSION="8.6" .

# Run with code style check
docker build -t xml-lint:php-8.4 --build-arg=PHP_VERSION="8.4" --build-arg=PHP_CS_FIXER=true .

# Use this image to run xml-lint:
cd tests/functional/_testdata
docker run -it --rm -v "$PWD":/var/src -w /var/src xml-lint:php-8.4 -v .
```


Changelog
---------

For the changelog see the [CHANGELOG](CHANGELOG.md) file

License
-------

For the license and copyright see the [LICENSE](LICENSE) file
