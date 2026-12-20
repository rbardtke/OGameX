<?php

namespace OGame\Services;

use OGame\Models\EspionageReport;

/**
 * API keys of reports, like live OGame's: a key such as "sr-en-1-<hash>" on an espionage report can be pasted into a
 * combat simulator, which loads the report's data with it.
 *
 * Anyone with a key may read the report through it (as on live); the 40 hex digits of the hash are random, so a key
 * cannot be guessed or derived from a report id. Keys do not expire.
 */
class ReportApiKeyService
{
    /**
     * Key type of espionage reports (live OGame: "sr-...").
     */
    public const string TYPE_ESPIONAGE_REPORT = 'sr';

    /**
     * Server number in a key. Live OGame puts the universe number there; an OGameX installation runs one universe.
     */
    public const int SERVER_NUMBER = 1;

    /**
     * Key format: type, two-letter language, server number and the 40 hex digit hash.
     */
    private const string KEY_PATTERN = '/^(sr)-([a-z]{2})-(\d{1,5})-([0-9a-f]{40})$/';

    /**
     * A new random hash for a report's key.
     *
     * @return string
     */
    public static function generateHash(): string
    {
        return bin2hex(random_bytes(20));
    }

    /**
     * The full API key of an espionage report, or null if the report has none (not stored yet).
     *
     * @param EspionageReport $report
     * @return string|null
     */
    public function espionageReportKey(EspionageReport $report): string|null
    {
        if (empty($report->api_key)) {
            return null;
        }

        return self::TYPE_ESPIONAGE_REPORT . '-' . $this->language() . '-' . self::SERVER_NUMBER . '-' . $report->api_key;
    }

    /**
     * Find the espionage report of an API key. Null for a malformed key, a key of another type or an unknown key.
     *
     * @param string $key
     * @return EspionageReport|null
     */
    public function findEspionageReport(string $key): EspionageReport|null
    {
        $parts = $this->parse($key);
        if ($parts === null || $parts['type'] !== self::TYPE_ESPIONAGE_REPORT) {
            return null;
        }

        return EspionageReport::where('api_key', $parts['hash'])->first();
    }

    /**
     * Split a key into its parts, or null if it is not a well-formed key.
     *
     * @param string $key
     * @return array{type: string, language: string, server: int, hash: string}|null
     */
    public function parse(string $key): array|null
    {
        if (preg_match(self::KEY_PATTERN, strtolower(trim($key)), $matches) !== 1) {
            return null;
        }

        return [
            'type' => $matches[1],
            'language' => $matches[2],
            'server' => (int)$matches[3],
            'hash' => $matches[4],
        ];
    }

    /**
     * Language part of a key: the server's language (not the viewer's), so a report always shows the same key.
     *
     * @return string
     */
    private function language(): string
    {
        $language = strtolower(substr((string)config('app.fallback_locale', 'en'), 0, 2));

        return preg_match('/^[a-z]{2}$/', $language) === 1 ? $language : 'en';
    }
}
