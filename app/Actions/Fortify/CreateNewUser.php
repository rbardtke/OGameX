<?php

namespace OGame\Actions\Fortify;

use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use OGame\Models\User;
use OGame\Services\InitialUserDataService;
use RuntimeException;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private InitialUserDataService $initialUserDataService)
    {
    }

    /**
     * The first names to use when generating a unique username.
     *
     * @var array<string>
     */
    private array $firstNames = [
        "President", "Constable", "Commander", "Engineer", "Commodore",
        "Captain", "Czar", "Gamma", "Jarhead", "Technocrat",
        "Viceregent", "Admiral", "Emperor", "Tempus", "Geologist",
        "Chief", "Navigator", "Mariner", "Astro", "Pioneer",
        "Sentinel", "Vanguard", "Starlord", "Quasar", "Zenith",
        "Eclipse", "Nova", "Comet", "Pulsar", "Meteor",
        "Titan", "Orion", "Celestial", "Lunar", "Solar",
        "Photon", "Cosmic", "Nebula", "Stellar", "Voidwalker",
        "Galaxy", "Astrophysicist", "Quantum", "Sovereign", "Majesty",
        "Sentry", "Guardian", "Vortex", "Spectre", "Legend",
        "Chrono", "Mystic", "Paladin", "Arcane", "Sage",
        "Virtuoso", "Maverick", "Prophet", "Strategist", "Tactician",
        "Expeditionary", "Pioneer", "Visionary", "Vanguard", "Crusader",
        "Centurion", "Cosmonaut", "Astronaut", "Navigator", "Pathfinder",
        "Voyager", "Explorer", "Adventurer", "Ranger", "Wanderer",
        "Nomad", "Pilgrim", "Seeker", "Discoverer", "Scout",
        "Frontiersman", "Trailblazer", "Pioneer", "Innovator", "Inventor"
    ];

    /**
     * The last names to use when generating a unique username.
     *
     * @var array|string[]
     */
    private array $lastNames = [
        "Orbit", "Nova", "Quark", "Vega", "Rigel",
        "Io", "Europ", "Titan", "Ganym", "Calyp",
        "Atlas", "Deimos", "Phobos", "Janus", "Ariel",
        "Oberon", "Mir", "Leda", "Helio", "Sol",
        "Luna", "Mars", "Venus", "Earth", "Mer",
        "Jup", "Sat", "Uran", "Nept", "Pluto",
        "Eris", "Makem", "Haume", "Sedna", "Varun",
        "Quaoar", "Ixion", "Orcus", "Triton", "Nix",
        "Hydra", "Charon", "Styx", "Kerber", "Logos",
        "Comet", "Dactyl", "Ida", "Gaspra", "Mathi",
        "Bennu", "Borrel", "Ymir", "Paalia", "Namaka",
        "Haiku", "Fornj", "Surtur", "Thrymr", "Skathi",
        "Tayget", "Elara", "Janus", "Mimas", "Encel",
        "Thalas", "Arche", "Iapet", "Dione", "Rhea",
        "Kiviuq", "Ijira", "Tarqeq",
        "Varda", "Quirin", "Sila", "Numis", "Orcus",
        "Rhode", "Helik", "Kalyp", "Kore",
        "Phorc", "Deuc", "Neso", "Bergel", "Sirona",
        "Galax", "Cosmo", "Astro", "Stela", "Nebul",
        "Siriu", "Vega", "Altai", "Denib", "Fomal",
        "Orion", "Lyra", "Cygns", "Aquil", "Draco",
        "Solis", "Lunae", "Terra", "Aeria", "Caeli",
        "Zephy", "Borel", "Eurus", "Notus", "Austro"
    ];

    /**
     * Generate a random name based on the first and last name arrays.
     *
     * @return string
     */
    private function generateName(): string
    {
        $firstName = $this->firstNames[array_rand($this->firstNames)];
        $lastName = $this->lastNames[array_rand($this->lastNames)];
        return $firstName . ' ' . $lastName;
    }

    /**
     * Generate a unique username suffix based on the attempt number.
     *
     * @param int $attempt
     * @return int
     */
    private function getUniqueSuffix(int $attempt): int
    {
        return rand(100 * $attempt, 999 * $attempt);
    }

    /**
     * Generate a unique username that is not already in use.
     *
     * @return string
     */
    public function generateUniqueName(): string
    {
        $attempt = 0;
        do {
            // Generate a more unique name by adding digits or initials.
            $username = $this->generateName();
            if ($attempt >= 5) {
                // After 5 attempts, start adding numeric values to ensure uniqueness.
                $username .= $this->getUniqueSuffix($attempt);
            }
            $attempt++;
        } while (User::where('username', $username)->exists() && $attempt < 10);

        if ($attempt >= 10) {
            // As a last resort, append a large random number or a timestamp.
            $username .= '_' . time();
        }

        return $username;
    }

    /**
     * Validate and create a newly registered user.
     *
     * @param array<string, string> $input
     * @throws ValidationException
     * @throws Exception
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validateWithBag('register');

        return $this->createPlayer($input['email'], Hash::make($input['password']));
    }

    /**
     * Create a player with planets, tech record and welcome message in the current universe.
     *
     * @param string $email
     * @param string $passwordHash Already hashed password.
     * @param string $lang
     * @param bool|null $admin True or false to set the admin role, also for the universe's first player; null gives it
     *     to the universe's first player.
     * @throws Exception
     */
    public function createPlayer(string $email, string $passwordHash, string $lang = 'en', bool|null $admin = null): User
    {
        $user = $this->createUser($email, $passwordHash, $lang, $admin);

        // Check if the user is the first registered user
        if ($admin ?? User::count() === 1) {
            $user->assignRole('admin');
            if ($admin === null) {
                $user->username = 'Admin';
                $user->save();
            }
        }

        $this->initialUserDataService->createFor($user);

        return $user;
    }

    /**
     * Create the user record. The generated username can be taken by another registration at the same moment: try again
     * with a new one then. Only this step is repeated, once the user exists its email would be taken.
     */
    private function createUser(string $email, string $passwordHash, string $lang, bool|null $admin): User
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(function () use ($email, $passwordHash, $lang, $admin): User {
                    $username = $this->generateUniqueName();
                    /** @var User $user */
                    $user = User::create([
                        'lang' => $lang,
                        'username' => $username,
                        'email' => $email,
                        'password' => $passwordHash,
                    ]);

                    // The model makes the first player of a universe its Admin.
                    if ($admin === false && $user->hasRole('admin')) {
                        $user->removeRole('admin');
                        $user->username = $username;
                        $user->save();
                    }

                    return $user;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($e->index !== 'users_username_unique') {
                    throw $e;
                }
            }
        }

        throw new RuntimeException('Failed to create a unique username after 5 attempts.');
    }
}
