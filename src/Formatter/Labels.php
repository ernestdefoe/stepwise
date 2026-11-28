<?php

namespace ErnestDefoe\Stepwise\Formatter;

use ErnestDefoe\Stepwise\Money;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The words and numbers on a guide card, in the reader's language.
 *
 * Resolved per render rather than baked into the compiled templates, so a
 * forum with several languages shows each reader their own.
 */
class Labels
{
    public const CURRENCY = 'ernestdefoe-stepwise.currency';

    public function __construct(private readonly TranslatorInterface $translator, private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function get(string $key): string
    {
        return $this->trans($key);
    }

    /** "1 h 30 min". */
    public function duration(int $seconds): string
    {
        $parts = [];
        $units = ['days' => intdiv($seconds, 86400), 'hours' => intdiv($seconds % 86400, 3600), 'minutes' => intdiv($seconds % 3600, 60), 'seconds' => $seconds % 60];
        foreach ($units as $unit => $count) {
            if ($count > 0) {
                $parts[] = $this->trans('duration.'.$unit, ['count' => $count]);
            }
        }

        return implode(' ', $parts);
    }

    /** "$15.00" where PHP has intl, "15 USD" where it does not; the browser localises it either way (card.ts). */
    public function money(int $minor): string
    {
        $currency = $this->currency();

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($this->translator->getLocale(), \NumberFormatter::CURRENCY);
            $text = $formatter->formatCurrency($minor / 100, $currency);
            if (is_string($text) && $text !== '') {
                return $text;
            }
        }

        return Money::plain($minor).' '.$currency;
    }

    public function currency(): string
    {
        $code = strtoupper(trim((string) $this->settings->get(self::CURRENCY)));

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : 'USD';
    }

    /**
     * The reader's words. Core falls back to English for a language that lacks
     * a key, and this extension always ships English (locale/en.yml).
     *
     * @param array<string, int> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return (string) $this->translator->trans('ernestdefoe-stepwise.forum.card.'.$key, $parameters);
    }
}
