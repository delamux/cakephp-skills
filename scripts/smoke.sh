#!/usr/bin/env bash
# End-to-end check of the kit on a fresh cakephp/app skeleton (needs network, php, composer, git).
# Env: SMOKE_APP_VERSION (default ^5), KEEP_SMOKE_DIR=1 keeps the work dir,
# SMOKE_WORK_ROOT (default ${XDG_CACHE_HOME:-$HOME/.cache}/cake-skills-smoke) holds the work dir.
set -euo pipefail

SELF="$0"
KIT_ROOT="$(CDPATH='' cd -- "$(dirname -- "$SELF")/.." >/dev/null && pwd -P)"
APP_VERSION="${SMOKE_APP_VERSION:-^5}"

# Not under TMPDIR: the CakePHP coding standard excludes every path matching /*/tmp/ from phpcs,
# so an app under e.g. /private/tmp/... would have no files to check and step 4b would fail.
WORK_ROOT="${SMOKE_WORK_ROOT:-${XDG_CACHE_HOME:-$HOME/.cache}/cake-skills-smoke}"
mkdir -p "$WORK_ROOT"
WORK="$(mktemp -d "$WORK_ROOT/run.XXXXXX")"
WORK="$(CDPATH='' cd -- "$WORK" >/dev/null && pwd -P)"
APP="$WORK/app"

cleanup() {
    if [ "${KEEP_SMOKE_DIR:-0}" = "1" ]; then
        echo "Smoke dir kept at: $WORK"
    else
        rm -rf "$WORK"
    fi
}
trap cleanup EXIT

fail() {
    echo "SMOKE FAILED: $1" >&2
    exit 1
}

case "$WORK/" in
    /*/tmp/*) fail "work dir $WORK is inside a tmp/ directory, which the CakePHP coding standard excludes from phpcs; set SMOKE_WORK_ROOT elsewhere" ;;
esac

step() {
    echo "==> $1"
}

for tool in php composer git perl; do
    command -v "$tool" >/dev/null 2>&1 || fail "required tool not found: $tool"
done

# --- 1. skeleton -----------------------------------------------------------
step "1. composer create-project cakephp/app:$APP_VERSION"
(cd "$WORK" && composer create-project --no-interaction --prefer-dist "cakephp/app:$APP_VERSION" app >"$WORK/create.log" 2>&1) \
    || { tail -n 30 "$WORK/create.log" >&2; fail "composer create-project failed"; }

# SQLite for both connections, through the env vars the skeleton's app_local.php reads.
export DATABASE_URL="sqlite:///$APP/tmp/smoke.sqlite"
export DATABASE_TEST_URL="sqlite:///$APP/tmp/smoke_test.sqlite"
cd "$APP"

# --- 2. install the kit ----------------------------------------------------
step "2. install.sh"
"$KIT_ROOT/install.sh" "$APP" >"$WORK/install.log" 2>&1 \
    || { tail -n 30 "$WORK/install.log" >&2; fail "install.sh failed"; }
[ -f tests/TestCase/ArchitectureTest.php ] || fail "install.sh did not copy tests/TestCase/ArchitectureTest.php"

# --- 3. schema and baked code ----------------------------------------------
step "3. migrations and bake all"
bin/cake bake migration CreateUsers email:string --quiet >"$WORK/bake.log" 2>&1 \
    || { tail -n 30 "$WORK/bake.log" >&2; fail "bake migration CreateUsers failed"; }
sleep 1 # distinct migration versions
bin/cake bake migration CreateArticles user_id:integer title:string body:text --quiet >>"$WORK/bake.log" 2>&1 \
    || { tail -n 30 "$WORK/bake.log" >&2; fail "bake migration CreateArticles failed"; }
bin/cake migrations migrate >>"$WORK/bake.log" 2>&1 \
    || { tail -n 30 "$WORK/bake.log" >&2; fail "migrations migrate failed"; }
bin/cake bake all Users --force --quiet >>"$WORK/bake.log" 2>&1 \
    || { tail -n 30 "$WORK/bake.log" >&2; fail "bake all Users failed"; }
bin/cake bake all Articles --force --quiet >>"$WORK/bake.log" 2>&1 \
    || { tail -n 30 "$WORK/bake.log" >&2; fail "bake all Articles failed"; }
[ -f src/Controller/ArticlesController.php ] || fail "bake did not create ArticlesController"
[ -f templates/Articles/index.php ] || fail "bake did not create templates/Articles/index.php"

# Baseline commit so later steps can diff against it (local identity, project-only).
git init -q
git config user.name "Smoke"
git config user.email "smoke@example.invalid"
git add -A >/dev/null
git -c commit.gpgsign=false commit -q --no-verify -m "baseline"

# --- 4. architecture test passes on baked code ------------------------------
ARCH="tests/TestCase/ArchitectureTest.php"

step "4. ArchitectureTest passes on the baked app"
if ! out="$(vendor/bin/phpunit "$ARCH" 2>&1)"; then
    printf '%s\n' "$out" >&2
    fail "ArchitectureTest failed on the baked app"
fi

step "4b. composer cs-check passes on the installed and baked app"
# Bake output is not PHPCS-clean; in a session the php-style hook runs phpcbf on each edited file.
# Do the same for the baked files only: the kit's own files must pass cs-check untouched.
vendor/bin/phpcbf --ignore='*/tests/TestCase/ArchitectureTest.php' src tests >/dev/null 2>&1 || true
if ! out="$(composer cs-check --no-interaction 2>&1)"; then
    printf '%s\n' "$out" >&2
    fail "composer cs-check failed on the installed and baked app"
fi

step "4c. PHPStan passes on the installed and baked app (what /task-validate runs)"
# The install documented in the README, step 3 (After installing).
composer config --no-interaction allow-plugins.phpstan/extension-installer true >"$WORK/phpstan.log" 2>&1 \
    || { tail -n 30 "$WORK/phpstan.log" >&2; fail "composer config allow-plugins failed"; }
composer require --dev --no-interaction phpstan/phpstan phpstan/extension-installer cakedc/cakephp-phpstan >>"$WORK/phpstan.log" 2>&1 \
    || { tail -n 30 "$WORK/phpstan.log" >&2; fail "composer require of PHPStan failed"; }
# The phpstan.neon documented in cakephp-conventions/references/phpstan.md, verbatim.
cat > phpstan.neon <<'NEON'
parameters:
    level: 8
    treatPhpDocTypesAsCertain: false
    ignoreErrors:
        -
            identifier: missingType.generics
            reportUnmatched: false
        -
            identifier: missingType.iterableValue
            reportUnmatched: false
    paths:
        - src/
    bootstrapFiles:
        - config/bootstrap.php
NEON
# The documented fix for the 5.4 skeleton's stale generic tag (a no-op once the skeleton drops it).
perl -ni -e 'print unless m{^\s*\*\s*\@extends \\Cake\\Http\\BaseApplication<}' src/Application.php
if ! out="$(vendor/bin/phpstan analyse --no-progress 2>&1)"; then
    printf '%s\n' "$out" >&2
    fail "PHPStan failed on the installed and baked app"
fi
git checkout -q -- . # back to the baseline commit (composer.json and composer.lock included) for the next steps

# --- 5. seeded violations ---------------------------------------------------
revert() {
    # Only ever inside the temp project.
    [ "$(pwd -P)" = "$APP" ] || fail "refusing to revert outside the temp project"
    git checkout -q -- .
    git clean -qfd
}

expect_violation() {
    local label="$1" rule="$2" out
    if out="$(vendor/bin/phpunit "$ARCH" 2>&1)"; then
        printf '%s\n' "$out" >&2
        revert
        fail "$label: phpunit passed but should have failed"
    fi
    if ! printf '%s' "$out" | grep -qF "[$rule]"; then
        printf '%s\n' "$out" >&2
        revert
        fail "$label: phpunit failed without rule id [$rule]"
    fi
    revert
}

CONTROLLER="src/Controller/ArticlesController.php"

step "5a. controller builds a query -> controllers-do-not-build-queries"
perl -0pi -e 's/(\$this->Articles->find\(\))/$1->where(["Articles.id >" => 0])/' "$CONTROLLER"
grep -q 'Articles.id >' "$CONTROLLER" || fail "5a: could not seed the violation into $CONTROLLER"
expect_violation "5a" "controllers-do-not-build-queries"

step "5b. *Service class -> no-service"
mkdir -p src/Service
cat > src/Service/FooService.php <<'PHP'
<?php
declare(strict_types=1);

namespace App\Service;

class FooService
{
}
PHP
expect_violation "5b" "no-service"

step "5c. Domain imports the ORM -> domain-is-pure"
mkdir -p src/Domain/Pricing
cat > src/Domain/Pricing/Bad.php <<'PHP'
<?php
declare(strict_types=1);

namespace App\Domain\Pricing;

use Cake\ORM\Table;

class Bad
{
}
PHP
expect_violation "5c" "domain-is-pure"

step "5d. template queries -> templates-do-not-query"
printf '%s\n' "<?= \$this->fetchTable('Articles')->find()->count() ?>" >> templates/Articles/index.php
expect_violation "5d" "templates-do-not-query"

step "5e. controller opens a transaction -> controllers-do-not-open-transactions"
perl -0pi -e 's/(function index\([^)]*\)[^\{]*\{\n)/$1        \$this->Articles->getConnection()->transactional(fn () => true);\n/' "$CONTROLLER"
grep -q 'transactional' "$CONTROLLER" || fail "5e: could not seed the violation into $CONTROLLER"
expect_violation "5e" "controllers-do-not-open-transactions"

step "5f. UseCase imports a vendor SDK -> core-does-not-import-infrastructure"
mkdir -p src/UseCase/Images
cat > src/UseCase/Images/UploadImage.php <<'PHP'
<?php
declare(strict_types=1);

namespace App\UseCase\Images;

use Aws\S3\S3Client;

final class UploadImage
{
}
PHP
expect_violation "5f" "core-does-not-import-infrastructure"

# --- 6. idempotent re-install -----------------------------------------------
step "6. install.sh is idempotent"
if ! out="$("$KIT_ROOT/install.sh" "$APP" 2>&1)"; then
    printf '%s\n' "$out" >&2
    fail "second install.sh run failed"
fi
printf '%s' "$out" | grep -q 'Skipped (already exist):' || { printf '%s\n' "$out" >&2; fail "second install.sh run did not list 'Skipped (already exist):'"; }
status="$(git status --porcelain)"
if [ -n "$status" ]; then
    printf '%s\n' "$status" >&2
    fail "second install.sh run changed the project"
fi

# --- 7. openspec ------------------------------------------------------------
step "7. openspec validate"
if command -v openspec >/dev/null 2>&1; then
    if ! out="$(openspec validate --all --no-interactive 2>&1 </dev/null)"; then
        # A project with no changes or specs has nothing to validate: not a failure.
        if printf '%s' "$out" | grep -qiE 'no items found|nothing to validate|no changes|no specs'; then
            echo "openspec: nothing to validate"
        else
            printf '%s\n' "$out" >&2
            fail "openspec validate --all failed"
        fi
    fi
else
    echo "openspec CLI not found: skipping"
fi

echo "SMOKE OK"
