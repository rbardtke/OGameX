<?php

namespace OGame\GameMessages\Abstracts;

use Exception;
use OGame\Facades\AppUtil;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Services\BbCodeParserService;

/**
 * GameMessage class which contains unique parsing logic for a specific message type.
 */
abstract class GameMessage
{
    /**
     * @var string The key of the message. This is used to identify the message in the language files.
     */
    protected string $key;

    /**
     * @var array<string> The params that the message requires to be filled.
     */
    protected array $params;

    /**
     * @var array<string> The params written by a player in the BBCode editor. All other params are printed as plain text.
     */
    protected array $bbCodeParams = [];

    /**
     * Params that hold a player name as PlayerService::getUsername() returns it: an admin's name comes in a span.
     */
    private const array PLAYER_NAME_PARAMS = ['sender_name', 'attacker_name'];

    /**
     * @var string The tab of the message. This is used to group messages in the game messages page.
     */
    protected string $tab;

    /**
     * @var string The subtab of the message. This is used to group messages in the game messages page.
     */
    protected string $subtab;

    /**
     * @var Message The message model from the database.
     */
    protected Message $message;

    /**
     * GameMessage constructor.
     *
     * @param Message $message
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PlayerServiceFactory $playerServiceFactory
     */
    public function __construct(Message $message, protected PlanetServiceFactory $planetServiceFactory, protected PlayerServiceFactory $playerServiceFactory)
    {
        // Clone the message to prevent any changes to the original message affecting this object.
        // This is important because otherwise mutations such as setting the viewed flag after loading this object
        // would affect this object's state as well.
        $this->message = clone $message;
        $this->initialize();
    }

    /**
     * Initialize the message with the key, params, tab and subtab.
     *
     * @return void
     */
    abstract protected function initialize(): void;

    /**
     * Returns whether the message is unread.
     *
     * @return bool
     */
    public function isUnread(): bool
    {
        return !$this->message->viewed;
    }

    /**
     * Whether the subject is HTML (planet links): fleet messages, which the Fleets tab prints as they are. Lists of
     * other tabs (the Favourites tab, shared reports) print those the same way and escape all other subjects.
     * @return bool
     */
    public function hasHtmlSubject(): bool
    {
        return $this->tab === 'fleets';
    }

    /**
     * Returns whether the message is marked as favourite.
     * @return bool
     */
    public function isFavourite(): bool
    {
        return (bool)$this->message->favourite;
    }

    /**
     * Get the ID of the message.
     *
     * @return int
     */
    public function getId(): int
    {
        return $this->message->id;
    }

    /**
     * Get the key of the message.
     *
     * @return string
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * Return the message creation date as a formatted string.
     *
     * @return string
     */
    public function getDateFormatted(): string
    {
        // Return in this format: 18.03.2024 14:50:38
        if ($this->message->created_at === null) {
            return '';
        }
        return $this->message->created_at->format('d.m.Y H:i:s');
    }

    /**
     * Returns the static sender of the message.
     *
     * @return string
     */
    public function getFrom(): string
    {
        return __('t_messages.' . $this->key . '.from');
    }

    /**
     * Returns the subject of the message.
     *
     * @return string
     */
    public function getSubject(): string
    {
        // Check if all the params are provided by checking all individual param names.
        if ($this->message->params === null) {
            $this->message->params = [];
        }

        $params = $this->checkParams($this->message->params);
        $params = $this->hasHtmlSubject() ? $this->htmlParams($params) : $this->plainParams($params);

        // Get the message subject from the language files.
        $translatedSubject = __('t_messages.' . $this->key . '.subject', $params);

        // Replace placeholders in translated body with actual values.
        return $this->replacePlaceholders($translatedSubject);
    }

    /**
     * Get the body of the message filled with provided params.
     *
     * @return string
     */
    public function getBody(): string
    {
        // Check if all the params are provided by checking all individual param names.
        if ($this->message->params === null) {
            $this->message->params = [];
        }

        $params = $this->checkParams($this->message->params);

        // Certain reserved params such as resources should be formatted with number_format.
        $params = $this->formatReservedParams($params);
        $params = $this->htmlParams($params);

        // Get the message body from the language files.
        $translatedBody = nl2br(__('t_messages.' . $this->key . '.body', $params));

        // Replace placeholders in translated body with actual values.
        return $this->replacePlaceholders($translatedBody);
    }

    /**
     * Get the body of the message for the full message view (overlay).
     *
     * @return string
     */
    public function getBodyFull(): string
    {
        // Default to the same body as the regular message.
        return $this->getBody();
    }

    /**
     * Returns the footer actions of the message.
     *
     * @return string
     */
    public function getFooterActions(): string
    {
        // TODO: implement footer actions for messages (e.g. attack planet, favorite message, etc).
        return '';
    }

    /**
     * Returns the footer details of the message.
     *
     * @return string
     */
    public function getFooterDetails(): string
    {
        // TODO: currently only implemented for espionage reports. If used for more message types
        // move logic to here from the espionage report class and abstract.
        return '';
    }

    /**
     * Build the URL for the full message view with tab/subtab context.
     *
     * @return string
     */
    protected function getFullMessageUrl(): string
    {
        $url = route('messages.ajax.getmessage', ['messageId' => $this->message->id]);
        $url .= '?tab=' . urlencode($this->tab) . '&subtab=' . urlencode($this->subtab);
        return $url;
    }

    /**
     * Get the params that the message requires to be filled.
     *
     * @return array<int, string>
     */
    public function getParams(): array
    {
        return $this->params;
    }

    /**
     * Get the tab of the message. This is used to group messages in the game messages page.
     *
     * @return string
     */
    public function getTab(): string
    {
        return $this->tab;
    }

    /**
     * Get the subtab of the message. This is used to group messages in the game messages page.
     *
     * @return string
     */
    public function getSubtab(): string
    {
        return $this->subtab;
    }

    /**
     * Check the provided params and fill in missing ones with "?undefined?".
     *
     * @param array<string, string> $params
     * @return array<string, string>
     */
    protected function checkParams(array $params): array
    {
        // Check if all the params are provided by checking all individual param names.
        foreach ($this->params as $param) {
            if (!array_key_exists($param, $params)) {
                // Replace param in message with "?undefined?" to indicate that the param is missing.
                $params[$param] = '?undefined?';
            }
        }

        return $params;
    }

    /**
     * Format reserved params such as resources.
     *
     * @param array<string, string> $params
     * @return array<string, string>
     */
    protected function formatReservedParams(array $params): array
    {
        // Certain reserved params such as resources should be formatted with number_format.
        foreach ($params as $key => $value) {
            if (in_array($key, [
                'metal',
                'crystal',
                'deuterium',
                'harvested_metal',
                'harvested_crystal',
                'harvested_deuterium',
                'storage_capacity',
                'ship_amount',
                'resource_amount',
            ])) {
                $params[$key] = AppUtil::formatNumber((int)$value);
            }
        }

        return $params;
    }

    /**
     * The params as HTML: text is escaped, whoever wrote it. The game's own [planet], [player] and [coordinates]
     * placeholders have no special characters, so they still become links afterwards.
     *
     * @param array<string, mixed> $params
     * @return array<string, string>
     */
    protected function htmlParams(array $params): array
    {
        foreach ($params as $key => $value) {
            $value = is_scalar($value) ? (string)$value : '';
            if (in_array($key, $this->bbCodeParams, true)) {
                // The parser's line breaks are complete; without the newlines the body does not get them twice.
                $params[$key] = str_replace(["\r", "\n"], '', resolve(BbCodeParserService::class)->parse($value));
            } elseif (in_array($key, self::PLAYER_NAME_PARAMS, true)) {
                $params[$key] = $this->playerNameHtml($value);
            } else {
                $params[$key] = e($value);
            }
        }

        return $params;
    }

    /**
     * The params as plain text, for texts the views escape.
     *
     * @param array<string, mixed> $params
     * @return array<string, string>
     */
    protected function plainParams(array $params): array
    {
        foreach ($params as $key => $value) {
            $value = is_scalar($value) ? (string)$value : '';
            $params[$key] = in_array($key, self::PLAYER_NAME_PARAMS, true) ? ($this->adminName($value) ?? $value) : $value;
        }

        return $params;
    }

    /**
     * A player name as HTML; the span around an admin's name is kept.
     */
    protected function playerNameHtml(string $name): string
    {
        $adminName = $this->adminName($name);

        return $adminName === null ? e($name) : '<span class="status_abbr_admin">' . e($adminName) . '</span>';
    }

    /**
     * The name inside the span PlayerService::getUsername() puts around an admin's name, or null without that span.
     */
    private function adminName(string $name): string|null
    {
        return preg_match('/^<span class="status_abbr_admin">([^<>]*)<\/span>$/', $name, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * Replace placeholders in the message body with actual values.
     *
     * @param string $body
     * @return string
     */
    protected function replacePlaceholders(string $body): string
    {
        // Find and replace the following placeholders:
        // [player]{playerId}[/player] with the player name.
        // [planet]{planetId}[/planet] with the planet name and coordinates.
        // [coordinates]{galaxy}:{system}:{position}[/coordinates] with coordinates.
        // [debrisfield]{galaxy}:{system}:{position}[/debrisfield] with coordinates.
        $body = preg_replace_callback('/\[player\](\d+)\[\/player\]/', function ($matches) {
            $playerService = null;
            try {
                $playerServiceFactory =  resolve(PlayerServiceFactory::class);
                $playerService = $playerServiceFactory->make((int)$matches[1]);
            } catch (Exception $e) {
                // Do nothing
            }

            if ($playerService !== null && $playerService->getId() > 0) {
                $playerName = $this->playerNameHtml($playerService->getUsername());
            } else {
                $playerName = 'Unknown Player';
            }

            return $playerName;
        }, $body) ?? '';

        $body = preg_replace_callback('/\[planet\](\d+)\[\/planet\]/', function ($matches) {
            $planetService = null;
            try {
                $planetServiceFactory = resolve(PlanetServiceFactory::class);
                $planetService = $planetServiceFactory->make((int)$matches[1]);
            } catch (Exception $e) {
                // Do nothing
            }

            if ($planetService !== null) {
                $planetIcon = '';
                $planetIconTitle = '';
                $planetIconHtml = '';
                switch ($planetService->getPlanetType()) {
                    case PlanetType::Planet:
                        $planetIconHtml = '<img src="' . asset('img/planets/medium/' . $planetService->getPlanetBiomeType() . '_' . $planetService->getPlanetImageType() . '.png') . '" width="16" height="16" class="tooltip js_hideTipOnMobile" title="Planet">';
                        break;
                    case PlanetType::Moon:
                        $planetIcon = 'moon';
                        $planetIconTitle = 'Moon';
                        break;
                    case PlanetType::DebrisField:
                        $planetIcon = 'tf';
                        $planetIcon = 'Debris Field';
                        break;
                }
                if (empty($planetIconHtml)) {
                    $planetIconHtml = '<figure class="planetIcon ' . $planetIcon . ' tooltip js_hideTipOnMobile" title="' . $planetIconTitle . '"></figure>';
                }
                $planetName = '<a href="' . route('galaxy.index', ['galaxy' => $planetService->getPlanetCoordinates()->galaxy, 'system' => $planetService->getPlanetCoordinates()->system, 'position' => $planetService->getPlanetCoordinates()->position]) . '" class="txt_link">'
                                . $planetIconHtml . ' '
                                . e($planetService->getPlanetName()) . ' [' . $planetService->getPlanetCoordinates()->asString() . ']</a>';
            } else {
                $planetName = 'Unknown Planet';
            }

            return $planetName;
        }, $body) ?? '';

        $body = preg_replace_callback('/\[coordinates\](\d+):(\d+):(\d+)\[\/coordinates\]/', function ($matches) {
            $coordinates = new Coordinate((int)$matches[1], (int)$matches[2], (int)$matches[3]);
            return '<a href="' . route('galaxy.index', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position]) . '" class="txt_link">
                                <figure class="planetIcon planet tooltip js_hideTipOnMobile" title="Planet"></figure>
                            [' . $coordinates->asString() . ']</a>';
        }, $body) ?? '';

        $body = preg_replace_callback('/\[debrisfield\](\d+):(\d+):(\d+)\[\/debrisfield\]/', function ($matches) {
            $coordinates = new Coordinate((int)$matches[1], (int)$matches[2], (int)$matches[3]);
            return '<a href="' . route('galaxy.index', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position]) . '" class="txt_link">
                                <figure class="planetIcon tf tooltip js_hideTipOnMobile" title="Planet"></figure>
                            debris field [' . $coordinates->asString() . ']</a>';
        }, $body) ?? '';

        return $body;
    }
}
