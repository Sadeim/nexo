<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The website's settings, read once per request.
 *
 * Setting::valueOf() costs three queries a call — first(), then key() twice —
 * and the old layout made about twenty of those calls per page. On a shared
 * host running at a load of fifteen that is the difference between a page
 * and a slow page. This reads the whole table once and answers from memory.
 *
 * Memoised on the REQUEST, not in a static: a long-lived process (a queue
 * worker, the test suite, which makes many requests in one process) must see
 * a setting changed by the previous request.
 *
 * Never throws. A missing settings table is a degraded footer, not a 500 on
 * every page of the site — the same rule Employee::publicBarbersCached()
 * follows, for the same reason.
 */
class Site
{
    private const KEY = 'site.settings';

    /** @param array<string, string|null> $values */
    private function __construct(private readonly array $values) {}

    public static function current(): self
    {
        $request = request();

        if ($request && $request->attributes->has(self::KEY)) {
            return $request->attributes->get(self::KEY);
        }

        try {
            $values = Setting::query()->pluck('value', 'key')->all();
        } catch (\Throwable $e) {
            Log::warning('Could not read site settings; rendering without them', ['err' => $e->getMessage()]);
            $values = [];
        }

        $site = new self($values);

        $request?->attributes->set(self::KEY, $site);

        return $site;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->values[$key] ?? null;

        return filled($value) ? (string) $value : $default;
    }

    /** A URL for a stored path, or the value itself when it already is one. */
    public function url(string $key): ?string
    {
        $value = $this->get($key);

        return $value ? asset($value) : null;
    }

    public function name(): string
    {
        return $this->get('site_title', 'Nexo Barbershop');
    }

    public function phone(): ?string
    {
        return $this->get('phone');
    }

    /**
     * tel: link for the stored phone, in E.164 where the number allows it.
     *
     * Ten digits are assumed to be a US number, which is the only kind this
     * shop has. Anything else is dialled as written rather than guessed at.
     */
    public function phoneHref(): ?string
    {
        $phone = $this->phone();

        if (! $phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        return 'tel:+'.$digits;
    }

    public function email(): ?string
    {
        return $this->get('email');
    }

    public function address(): ?string
    {
        return $this->get('address');
    }

    /** A social link, only when it is a real one rather than a seed value. */
    public function social(string $network): ?string
    {
        $url = $this->get($network);

        if (! $url || ! Str::startsWith($url, ['http://', 'https://'])) {
            return null;
        }

        // The seeders ship company/example links; never print those.
        return Str::contains($url, '/example') ? null : $url;
    }
}
