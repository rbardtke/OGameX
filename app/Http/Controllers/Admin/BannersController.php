<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;
use OGame\Services\BannerService;
use OGame\Services\EventRegistry;

/**
 * Admin setup of the banner beside the planet list: the banners, when each one shows and what happens when several
 * events run at once.
 */
class BannersController extends OGameController
{
    /** In kilobytes; nginx refuses requests over 1 MB unless it is configured otherwise. */
    private const int MAX_IMAGE_SIZE = 900;

    public function index(BannerService $banners, EventRegistry $events): View
    {
        $config = $banners->config();
        $now = (int)Date::now()->timestamp;
        $shown = array_column($banners->current($now), 'id');

        $whenOptions = [];
        foreach ($events->keys() as $key) {
            $whenOptions[BannerService::WHEN_EVENT . $key] = (string)__('t_banners.when_event', ['event' => $events->title($key)]);
        }
        $whenOptions[BannerService::WHEN_PERIOD] = (string)__('t_banners.when_period');
        $whenOptions[BannerService::WHEN_FALLBACK] = (string)__('t_banners.when_fallback');

        $rows = [];
        foreach ($config['banners'] as $banner) {
            // The event of a disabled module stays selected.
            $whenOptions[$banner['when']] ??= (string)__('t_banners.when_missing', ['event' => substr($banner['when'], strlen(BannerService::WHEN_EVENT))]);
            $rows[] = [
                'start' => $this->inputValue($banner['start']),
                'end' => $this->inputValue($banner['end']),
                'status' => match (true) {
                    !$banner['enabled'] => 'off',
                    in_array($banner['id'], $shown, true) => 'shown',
                    $banners->isRunning($banner, $now) => 'hidden',
                    default => 'waiting',
                },
            ] + $banner;
        }

        return view('ingame.admin.banners')->with([
            'display' => $config['display'],
            'seconds' => $config['seconds'],
            'banners' => $rows,
            'images' => $banners->images(),
            'whenOptions' => $whenOptions,
            'events' => array_map(static fn (string $key): array => [
                'title' => $events->title($key),
                'active' => $events->isActive($key, $now),
                'banners' => count(array_filter($config['banners'], static fn (array $banner): bool => $banner['enabled'] && $banner['when'] === BannerService::WHEN_EVENT . $key)),
            ], $events->keys()),
            'maxImageSize' => self::MAX_IMAGE_SIZE,
        ]);
    }

    public function update(Request $request, BannerService $banners): RedirectResponse
    {
        if ($request->input('reset') === '1') {
            $banners->reset();

            return redirect()->route('admin.banners.index')->with('success', __('t_banners.reset_done'));
        }

        $request->validate(
            ['banners.*.upload' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:' . self::MAX_IMAGE_SIZE]],
            ['banners.*.upload.*' => __('t_banners.bad_image', ['size' => self::MAX_IMAGE_SIZE])],
        );

        $rows = [];
        foreach ((array)$request->input('banners', []) as $i => $row) {
            if (!is_array($row) || ($row['delete'] ?? '') === '1') {
                continue;
            }
            $upload = $request->file('banners.' . $i . '.upload');
            $hasUpload = $upload instanceof UploadedFile;
            if (!$hasUpload && ($row['image'] ?? '') === '') {
                // The empty row for a new banner; an existing banner and a row that was filled in need a picture.
                if ((int)($row['id'] ?? 0) > 0 || trim(($row['title'] ?? '') . ($row['link'] ?? '')) !== '') {
                    return $this->refuse((string)__('t_banners.no_image'));
                }
                continue;
            }
            $link = trim((string)($row['link'] ?? ''));
            if ($link !== '' && !BannerService::isLink($link)) {
                return $this->refuse((string)__('t_banners.bad_link', ['link' => $link]));
            }
            $rows[] = [
                'id' => (int)($row['id'] ?? 0),
                'image' => $hasUpload ? $banners->storeImage($upload) : (string)$row['image'],
                'title' => (string)($row['title'] ?? ''),
                'link' => $link,
                'when' => (string)($row['when'] ?? ''),
                'start' => $this->timestamp($row['start'] ?? null),
                'end' => $this->timestamp($row['end'] ?? null),
                'enabled' => ($row['enabled'] ?? '') === '1',
                'order' => (int)($row['order'] ?? 0),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        $banners->saveConfig([
            'display' => (string)$request->input('display', BannerService::DISPLAY_ROTATE),
            'seconds' => (int)$request->input('seconds', BannerService::DEFAULT_SECONDS),
            'banners' => $rows,
        ]);

        return redirect()->route('admin.banners.index')->with('success', __('t_banners.saved'));
    }

    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('admin.banners.index')->with('error', $message);
    }

    private function inputValue(int|null $time): string
    {
        return $time === null ? '' : Date::createFromTimestamp($time, (string)config('app.timezone'))->format('Y-m-d\TH:i');
    }

    private function timestamp(mixed $value): int|null
    {
        if (!is_string($value) || !Date::hasFormat($value, 'Y-m-d\TH:i')) {
            return null;
        }

        return (int)Date::createFromFormat('Y-m-d\TH:i', $value, (string)config('app.timezone'))?->timestamp;
    }
}
