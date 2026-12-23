<?php

namespace OGame\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

/**
 * The banner beside the planet list. The admin keeps an ordered list of banners; each one shows while an event runs,
 * in a set period, or as the fallback when no other banner is due. When several are due (events can overlap) they
 * rotate, only the topmost shows, or one the admin picked.
 */
class BannerService
{
    public const string SETTING = 'event_banners';

    /** What shows when several banners are due; a banner's id (as a string) shows that one. */
    public const string DISPLAY_ROTATE = 'rotate';
    public const string DISPLAY_FIRST = 'first';

    /** When a banner shows; an event is "event:" and its key in the EventRegistry. */
    public const string WHEN_FALLBACK = 'fallback';
    public const string WHEN_PERIOD = 'period';
    public const string WHEN_EVENT = 'event:';

    public const int DEFAULT_SECONDS = 15;
    public const int MAX_SECONDS = 3600;

    private const string BUILT_IN_PATH = '/img/banners/';
    private const string UPLOAD_PATH = '/banner-image/';
    private const string UPLOAD_FOLDER = 'banners';
    private const string FILE_PATTERN = '/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|gif|webp)$/';

    public function __construct(private SettingsService $settingsService, private EventRegistry $events)
    {
    }

    /**
     * The setup; without one, the shop banner as the fallback.
     *
     * @return array{display: string, seconds: int, banners: array<int, array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool}>}
     */
    public function config(): array
    {
        $config = json_decode($this->settingsService->get(self::SETTING), true);
        if (!is_array($config)) {
            $config = ['banners' => [[
                'id' => 1,
                'image' => self::BUILT_IN_PATH . 'de0dadddb0285ba78b026ce18fc898.jpg',
                'link' => '/shop',
                'when' => self::WHEN_FALLBACK,
                'enabled' => true,
            ]]];
        }

        return $this->clean($config);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function saveConfig(array $config): void
    {
        $this->settingsService->set(self::SETTING, (string)json_encode($this->clean($config)));
    }

    public function reset(): void
    {
        $this->settingsService->set(self::SETTING, '');
    }

    /**
     * The banners to show now, with their links; more than one only when they rotate.
     *
     * @return array<int, array{id: int, image: string, title: string, url: string|null}>
     */
    public function current(int|null $time = null): array
    {
        $config = $this->config();
        $due = $this->due($config['banners'], $time ?? (int)Date::now()->timestamp);
        if ($config['display'] === self::DISPLAY_FIRST) {
            $due = array_slice($due, 0, 1);
        } elseif ($config['display'] !== self::DISPLAY_ROTATE) {
            // The picked banner while it is due, else all others take turns.
            $picked = array_values(array_filter($due, static fn (array $banner): bool => (string)$banner['id'] === $config['display']));
            $due = $picked === [] ? $due : $picked;
        }

        return array_map(fn (array $banner): array => [
            'id' => $banner['id'],
            'image' => $banner['image'],
            'title' => $banner['title'],
            'url' => $this->url($banner),
        ], $due);
    }

    /**
     * Seconds until the next banner; 0 picks one at random on every page.
     */
    public function seconds(): int
    {
        return $this->config()['seconds'];
    }

    /**
     * Whether an event or period banner is due at a time (a fallback never is by itself).
     *
     * @param array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool} $banner
     */
    public function isRunning(array $banner, int $time): bool
    {
        if ($banner['when'] === self::WHEN_PERIOD) {
            return ($banner['start'] === null || $time >= $banner['start']) && ($banner['end'] === null || $time < $banner['end']);
        }

        return str_starts_with($banner['when'], self::WHEN_EVENT)
            && $this->events->isActive(substr($banner['when'], strlen(self::WHEN_EVENT)), $time);
    }

    /**
     * The pictures to choose from: the game's own and the uploaded ones.
     *
     * @return array<int, string>
     */
    public function images(): array
    {
        $images = [];
        foreach (glob(public_path(self::BUILT_IN_PATH . '*')) ?: [] as $file) {
            $images[] = self::BUILT_IN_PATH . basename($file);
        }
        foreach (Storage::disk('public')->files(self::UPLOAD_FOLDER) as $file) {
            $images[] = self::UPLOAD_PATH . basename($file);
        }

        return array_values(array_filter($images, $this->isImagePath(...)));
    }

    /**
     * Store an uploaded picture (already checked to be one) under a name made from its content; returns its path.
     */
    public function storeImage(UploadedFile $file): string
    {
        $name = sha1((string)$file->get()) . '.' . $file->extension();
        Storage::disk('public')->putFileAs(self::UPLOAD_FOLDER, $file, $name);

        return self::UPLOAD_PATH . $name;
    }

    /**
     * The full path of an uploaded picture, null when there is none of that name.
     */
    public function uploadedFile(string $name): string|null
    {
        $path = self::UPLOAD_FOLDER . '/' . $name;

        return preg_match(self::FILE_PATTERN, $name) === 1 && Storage::disk('public')->exists($path)
            ? Storage::disk('public')->path($path)
            : null;
    }

    /**
     * A page of the game ("/shop") or a full web address.
     */
    public static function isLink(string $link): bool
    {
        return preg_match('~^(/(?![/\\\\])|https?://)[^\s"<>]*$~i', $link) === 1;
    }

    /**
     * @param array<int, array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool}> $banners
     * @return array<int, array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool}>
     */
    private function due(array $banners, int $time): array
    {
        $banners = array_filter($banners, static fn (array $banner): bool => $banner['enabled']);
        $running = array_filter($banners, fn (array $banner): bool => $this->isRunning($banner, $time));

        return array_values($running !== []
            ? $running
            : array_filter($banners, static fn (array $banner): bool => $banner['when'] === self::WHEN_FALLBACK));
    }

    /**
     * The banner's own link, else its event's page.
     *
     * @param array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool} $banner
     */
    private function url(array $banner): string|null
    {
        if ($banner['link'] !== '') {
            return $banner['link'];
        }

        return str_starts_with($banner['when'], self::WHEN_EVENT)
            ? $this->events->url(substr($banner['when'], strlen(self::WHEN_EVENT)))
            : null;
    }

    private function isImagePath(string $image): bool
    {
        foreach ([self::BUILT_IN_PATH, self::UPLOAD_PATH] as $folder) {
            if (str_starts_with($image, $folder) && preg_match(self::FILE_PATTERN, substr($image, strlen($folder))) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Banners of an event that is not registered are kept: its module may be enabled again.
     *
     * @param array<string, mixed> $config
     * @return array{display: string, seconds: int, banners: array<int, array{id: int, image: string, title: string, link: string, when: string, start: int|null, end: int|null, enabled: bool}>}
     */
    private function clean(array $config): array
    {
        $rows = array_filter((array)($config['banners'] ?? []), is_array(...));
        $nextId = max([0, ...array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $rows)]) + 1;
        $banners = [];
        foreach ($rows as $row) {
            $image = (string)($row['image'] ?? '');
            if (!$this->isImagePath($image)) {
                continue;
            }
            $when = (string)($row['when'] ?? '');
            $link = trim((string)($row['link'] ?? ''));
            $id = (int)($row['id'] ?? 0);
            $banners[] = [
                'id' => $id > 0 ? $id : $nextId++,
                'image' => $image,
                'title' => mb_substr(trim((string)($row['title'] ?? '')), 0, 100),
                'link' => self::isLink($link) ? $link : '',
                'when' => $when === self::WHEN_PERIOD || preg_match('/^event:[a-z0-9_]+$/', $when) === 1 ? $when : self::WHEN_FALLBACK,
                'start' => isset($row['start']) ? (int)$row['start'] : null,
                'end' => isset($row['end']) ? (int)$row['end'] : null,
                'enabled' => (bool)($row['enabled'] ?? false),
            ];
        }

        $display = (string)($config['display'] ?? self::DISPLAY_ROTATE);
        $displays = [self::DISPLAY_ROTATE, self::DISPLAY_FIRST, ...array_map(static fn (array $banner): string => (string)$banner['id'], $banners)];

        return [
            'display' => in_array($display, $displays, true) ? $display : self::DISPLAY_ROTATE,
            'seconds' => min(self::MAX_SECONDS, max(0, (int)($config['seconds'] ?? self::DEFAULT_SECONDS))),
            'banners' => $banners,
        ];
    }
}
