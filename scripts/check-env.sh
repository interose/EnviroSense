#!/bin/sh
# Fails when the prod configuration uses an environment variable that is not set.
# The deploy does not copy .env files, so new variables must be added to .env.local on the server.
#
# Run from the project directory: sh scripts/check-env.sh
#
# debug:container --env-vars only sees the variables in debug mode. It prints their values
# (e.g. DATABASE_URL), so only the list of missing variables is printed here.

# debug mode builds its own container in var/cache/prod: remove it, so the web server
# user builds the real one on the next request.
trap 'rm -rf var/cache/prod' EXIT

if ! output=$(APP_ENV=prod APP_DEBUG=1 php bin/console debug:container --env-vars 2>&1); then
    echo "Could not check the environment variables:"
    printf '%s\n' "$output" | grep -vE '^\s*[A-Z_]+\s' | tail -n 20
    exit 1
fi

missing=$(printf '%s\n' "$output" | sed -n '/variables are missing/,$p' | grep -E '^\s*\* ')

if [ -n "$missing" ]; then
    echo "Missing environment variables, add them to .env.local on the server:"
    printf '%s\n' "$missing"
    exit 1
fi

echo "All environment variables are set."
