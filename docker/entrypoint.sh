#!/bin/sh

role=${CONTAINER_ROLE:-none}

if [ ! -f /var/www/.env ]; then
    if [ -f /var/www/.env.example ]; then
        cp /var/www/.env.example /var/www/.env
        echo ".env file not found, copied .env.example to .env"
    else
        echo "Error: .env and .env.example files not found. Please create an .env file." >&2
        exit 1
    fi
fi

# Extract environment information
is_production=false
composer_failed=false
if grep -q "^APP_ENV=production" .env; then
    is_production=true
fi

# Configure Git to trust the working directory
git config --global --add safe.directory /var/www

# Docker stops this image with SIGQUIT, which a shell running as PID 1 ignores unless it has a trap.
# A command in the foreground finishes first.
trap 'exit 0' TERM INT QUIT

# Run PHP as www-data like php-fpm does, so a log file never ends up owned by root (php-fpm could not write to it).
# This replaces the current shell: call it in a subshell or in the background.
as_www_data() {
    if [ "$(id -u)" = "0" ]; then
        export HOME=/tmp
        exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
    else
        exec "$@"
    fi
}

# Run a long-running command as www-data and pass a stop on as SIGTERM (Reverb does not handle SIGQUIT).
run_service() {
    as_www_data "$@" &
    service_pid=$!
    trap 'kill -TERM "$service_pid"; wait "$service_pid"; exit' TERM INT QUIT
    wait "$service_pid"
}

# The app container installs the dependencies; on the first start that takes a while.
wait_for_dependencies() {
    while [ ! -f /var/www/vendor/autoload.php ]; do
        echo "Waiting for the app container to install the dependencies..."
        sleep 5
    done
}

# The value of a setting: the environment first, then the .env file.
setting() {
    eval "value=\${$1:-}"
    if [ -z "$value" ]; then
        value=$(grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f2- | sed 's/[[:space:]]#.*//' | tr -d '"' | tr -d "'" | tr -d '[:space:]')
    fi
    echo "${value:-$2}"
}

# On the first start the database needs longer than this container.
wait_for_database() {
    db_host=$(setting DB_HOST 127.0.0.1)
    db_port=$(setting DB_PORT 3306)
    deadline=$(($(date +%s) + 120))
    until mariadb-admin ping --silent --skip-ssl --connect-timeout=2 -h "$db_host" -P "$db_port" >/dev/null 2>&1; do
        if [ "$(date +%s)" -ge "$deadline" ]; then
            echo "Error: no database at $db_host:$db_port after two minutes." >&2
            return 1
        fi
        echo "Waiting for the database at $db_host:$db_port..."
        sleep 2
    done
}

# Every update brings its database changes; code that runs without them breaks the game, so a failure ends the start.
migrate_databases() {
    echo "Updating the database..."
    if ! (as_www_data php artisan migrate --force); then
        return 1
    fi

    # Only with several universes (MultiUniverse module, lobby installed) does this command work; no universe has the
    # id "_", so it runs nothing here.
    if (as_www_data php artisan ogamex:universe:run --universe=_ -- migrate) >/dev/null 2>&1; then
        echo "Updating the database of every universe..."
        (as_www_data php artisan ogamex:universe:run -- migrate --force)
    fi
}

if [ "$role" = "scheduler" ]; then
    wait_for_dependencies
    # Starts schedule:run at every full minute, also while an earlier one still works.
    run_service php /var/www/artisan schedule:work --no-interaction
elif [ "$role" = "queue" ]; then
    wait_for_dependencies
    run_service php /var/www/artisan queue:work --verbose --no-interaction
elif [ "$role" = "reverb" ]; then
    wait_for_dependencies
    run_service php /var/www/artisan reverb:start --host="${REVERB_SERVER_HOST:-0.0.0.0}" --port="${REVERB_SERVER_PORT:-8090}"
elif [ "$role" = "app" ]; then
    # Check APP_ENV and run appropriate composer install
    if [ "$is_production" = true ]; then
        echo "Production environment detected. Running composer install --no-dev..."
        composer install --no-dev || composer_failed=true
    else
        echo "Development environment detected. Running composer install..."
        composer install || composer_failed=true
    fi
    if [ "$composer_failed" = true ]; then
        if [ ! -f vendor/autoload.php ]; then
            echo "Error: composer install failed and there are no installed dependencies to start with (see above)." >&2
            exit 1
        fi
        echo "Warning: composer install failed; starting with the dependencies installed before." >&2
    fi

    # Generate APP_KEY if not set or empty in the .env file
    app_key=$(grep -E "^APP_KEY=" .env | cut -d '=' -f2 | tr -d '[:space:]' | tr -d '\r')
    if [ -z "$app_key" ]; then
        echo "APP_KEY is empty or not set. Generating a new key..."
        php artisan key:generate --force
    else
        echo "APP_KEY is set to: $app_key"
    fi

    # Whoever knows the chat server's secret can read every chat, so a production server gets one of its own.
    if [ "$is_production" = true ] && [ "$(setting BROADCAST_CONNECTION log)" = "reverb" ]; then
        case "$(setting REVERB_APP_SECRET)" in
            ""|ogamex-secret)
                echo "REVERB_APP_SECRET is empty or the example value. Generating a new one..."
                reverb_secret=$(php -r 'echo bin2hex(random_bytes(32));')
                if grep -q "^REVERB_APP_SECRET=" .env; then
                    sed -i "s/^REVERB_APP_SECRET=.*/REVERB_APP_SECRET=$reverb_secret/" .env
                else
                    printf '\nREVERB_APP_SECRET=%s\n' "$reverb_secret" >> .env
                fi
                ;;
        esac
    fi

    # Compile rust modules
    chmod +x ./rust/compile.sh
    ./rust/compile.sh

    # Ensure storage and bootstrap/cache have correct ownership for www-data: every role writes to them
    # (Laravel rewrites bootstrap/cache when a module is switched on or off).
    chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

    database_found=true
    wait_for_database || database_found=false

    if ! migrate_databases; then
        if [ "$database_found" = false ]; then
            echo "Error: could not migrate without a database. Check DB_HOST and DB_PORT in the .env file." >&2
        else
            echo "Error: a database migration failed (see above). OGameX does not start with a half-updated database." >&2
            echo "Fix the cause; the migrations run again at the next start of this container." >&2
        fi
        exit 1
    fi

    # Only run caching in production (as www-data to ensure correct file ownership)
    if [ "$is_production" = true ]; then
        echo "Production environment: Caching configurations..."
        (as_www_data sh -c "php artisan cache:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache")
    fi

    exec php-fpm
else
    echo "Could not match the container role \"$role\""
    exit 1
fi