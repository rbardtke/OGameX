# MultiUniverse module

Runs several universes in one OGameX install, like live OGame:

- **One lobby account** (email and password) for every universe. Registration is global.
- **A separate player in each universe.** The first login to a universe creates the player there,
  with a generated name and a home planet.
- **One database per universe**, each with its own server settings (speeds, name, Orion, …).
  The lobby has its own database for accounts, the universe list, login sessions and queued jobs.
- Players pick the universe in the **login dropdown**. A universe can also have its **own address**
  (such as `s2.example.com` or `s2.example.com:8080`). Logging in to that universe on the main address continues there with a
  one-time token.

With the module enabled but not installed, nothing changes.

## Setup

1. Enable the module on the admin **Modules** page.
2. Make the lobby and import the existing universe and its players. Their lobby accounts keep the
   same email and password:

   ```bash
   php artisan ogamex:universe:install
   ```

3. Add universes on the admin **Universes** page, or on the command line:

   ```bash
   php artisan ogamex:universe:create s2 "Second" --host=s2.example.com
   ```

4. Restart the queue worker once so it reads jobs from the lobby: `php artisan queue:restart`.

The lobby database is the first universe's database name with `_lobby` appended, unless
`MULTIUNIVERSE_LOBBY_DATABASE` is set. The database user needs the right to create databases.

## Running commands per universe

Each process plays in one universe. Set `OGAMEX_UNIVERSE` to its id, or run a command in every
universe:

```bash
php artisan ogamex:universe:run -- migrate --force
php artisan ogamex:universe:run --universe=s2 -- ogamex:some-command
```

With `OGAMEX_UNIVERSE` set, a command stops with an error when the lobby cannot be read.

After an update the start-up of the app container runs `migrate` in every universe, and stops when it
fails in one of them. Without the container, run it yourself as shown above.

The first universe's scheduler also starts the scheduler of every other universe, each in its own
process, so no extra scheduler is needed. One queue worker serves all universes: every job carries
its universe.

## Things to know

- There is one password: changing it in any universe, or resetting it, changes it for the lobby account and
  its players in every universe. A forgotten password can be reset on any address.
- A closed universe accepts no new players; those who already play there can still log in. A new universe
  is closed until its database is ready.
- The install makes the existing universe's admins **lobby admins**. A lobby admin's player is an admin in
  every universe added later; nobody else becomes admin by being the first player of a new universe.
- A universe can have its own admins (`ogamex:admin:assign-role`). They manage that universe only: the
  **Universes** and **Modules** pages change the whole install and are open to lobby admins only, and
  only a lobby admin can impersonate another one. To make an admin of the first universe a lobby admin,
  run `ogamex:universe:install` again.
- Modules are switched on and off for the whole install, not per universe.
