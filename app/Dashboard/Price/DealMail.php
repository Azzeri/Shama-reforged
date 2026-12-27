<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

use DateTimeImmutable;

/** Treść e-maila z dziennym raportem okazji: temat, HTML (style w linii) i wersja tekstowa */
final readonly class DealMail
{
    private const GREEN = '#15803d';

    private const MUTED = '#6b7280';

    private const GROUP_LABELS = ['na_oku' => 'Na oku', 'normalny' => 'Normalny', 'kiedys' => 'Kiedyś', 'czeka' => 'Czekają na poprzednią część'];

    /**
     * @param  array{new: list<array<string, mixed>>, ongoing: list<array<string, mixed>>, ended: list<array<string, mixed>>}  $report
     * @param  array<string, mixed>  $settings  ustawienia cen (domyślny próg)
     * @param  string|null  $staleSince  ostatnie udane sprawdzenie cen, gdy dane są nieaktualne
     */
    public function __construct(
        private array $report,
        private array $settings,
        private DateTimeImmutable $now,
        private ?string $staleSince = null,
        private ?string $appUrl = null,
    ) {}

    public function subject(): string
    {
        $new = count($this->report['new']);
        $ongoing = count($this->report['ongoing']);
        $parts = [$new > 0 ? self::plural($new, 'nowa okazja', 'nowe okazje', 'nowych okazji') : 'Brak nowych okazji'];
        if ($ongoing > 0) {
            $parts[] = $ongoing.' trwa';
        }
        $prefix = $this->staleSince !== null ? '⚠ ' : ($new > 0 ? '🆕 ' : '');

        return $prefix.'Ceny gier: '.implode(', ', $parts);
    }

    public function html(): string
    {
        $h = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES);
        $out = '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            .'<title>'.$h($this->subject()).'</title></head>'
            .'<body style="margin:0;padding:0;background:#f3f4f6;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#111827">'
            .'<div style="max-width:640px;margin:0 auto;padding:20px 12px">'
            .'<h1 style="font-size:20px;margin:0 0 4px">Okazje na gry</h1>'
            .'<p style="margin:0 0 16px;color:'.self::MUTED.';font-size:13px">'.$h($this->dateLine()).'</p>';

        if ($this->staleSince !== null) {
            $out .= '<div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:8px;padding:10px 12px;margin:0 0 16px;font-size:14px">'
                .'<strong>Ceny mogą być nieaktualne.</strong> '.$h($this->staleText()).'</div>';
        }

        $out .= $this->section('🆕 Nowe okazje', $this->report['new'], 'Dziś nic nowego.', true);
        $out .= $this->section('⏳ Trwające okazje', $this->report['ongoing'], 'Brak trwających okazji.', false);
        if ($this->report['ended'] !== []) {
            $out .= '<h2 style="font-size:15px;margin:24px 0 8px;color:'.self::MUTED.'">✖ Zakończone od ostatniego raportu</h2>'
                .'<ul style="margin:0;padding-left:20px;font-size:13px;color:'.self::MUTED.'">';
            foreach ($this->report['ended'] as $e) {
                $out .= '<li>'.$h($e['title']).' – trwała '.$h(self::duration($e['days']))
                    .', ostatnio '.$h(self::money($e['reported'])).($e['price'] !== null ? ', teraz '.$h(self::money($e['price'])) : '').'</li>';
            }
            $out .= '</ul>';
        }
        if ($this->appUrl !== null) {
            $out .= '<p style="margin:24px 0 0;font-size:13px"><a href="'.$h(rtrim($this->appUrl, '/').'/ceny').'" style="color:#2563eb">Otwórz stronę Ceny w dashboardzie</a></p>';
        }

        return $out.'<p style="margin:24px 0 0;font-size:11px;color:#9ca3af">Raport z Personal dashboard, raz dziennie około 18:00, po sprawdzeniu cen.'
            .' Progi okazji ustawiasz na stronie Ceny.</p></div></body></html>';
    }

    public function text(): string
    {
        $lines = ['Okazje na gry – '.$this->dateLine(), ''];
        if ($this->staleSince !== null) {
            $lines[] = '! Ceny mogą być nieaktualne. '.$this->staleText();
            $lines[] = '';
        }
        foreach (['new' => 'NOWE OKAZJE', 'ongoing' => 'TRWAJĄCE OKAZJE'] as $key => $title) {
            $lines[] = $title;
            if ($this->report[$key] === []) {
                $lines[] = '  (brak)';
            }
            $group = null;
            foreach ($this->report[$key] as $e) {
                if ($e['group'] !== $group) {
                    $group = $e['group'];
                    $lines[] = '  ['.(self::GROUP_LABELS[$group] ?? $group).']';
                }
                $lines[] = '- '.$e['title'].': '.self::money($e['price']).($e['cut'] > 0 ? ' (-'.$e['cut'].'%)' : '')
                    .($e['shop'] !== null ? ' w '.$e['shop'] : '');
                $lines[] = '  '.implode(' · ', $this->details($e, $key === 'new'));
                if ($e['url'] !== null) {
                    $lines[] = '  '.$e['url'];
                }
            }
            $lines[] = '';
        }
        if ($this->report['ended'] !== []) {
            $lines[] = 'ZAKOŃCZONE';
            foreach ($this->report['ended'] as $e) {
                $lines[] = '- '.$e['title'].' (trwała '.self::duration($e['days']).', ostatnio '.self::money($e['reported']).')';
            }
        }

        return implode("\n", $lines)."\n";
    }

    /** @param list<array<string, mixed>> $entries */
    private function section(string $title, array $entries, string $empty, bool $new): string
    {
        $h = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES);
        $accent = $new ? self::GREEN : '#2563eb';
        $out = '<h2 style="font-size:16px;margin:20px 0 8px;padding-bottom:6px;border-bottom:2px solid '.$accent.'">'
            .$h($title).($entries !== [] ? ' <span style="color:'.self::MUTED.';font-weight:normal">('.count($entries).')</span>' : '').'</h2>';
        if ($entries === []) {
            return $out.'<p style="margin:0;color:'.self::MUTED.';font-size:14px">'.$h($empty).'</p>';
        }
        $group = null;
        foreach ($entries as $e) {
            if ($e['group'] !== $group) {
                $group = $e['group'];
                $count = count(array_filter($entries, static fn (array $x): bool => $x['group'] === $group));
                $out .= '<h3 style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;margin:14px 0 6px;color:'.self::MUTED.'">'
                    .$h(self::GROUP_LABELS[$group] ?? $group).' · '.$count.'</h3>';
            }
            $badge = '';
            if ($new && ($e['kind'] ?? null) === 'cheaper') {
                $badge = '<span style="background:#dcfce7;color:'.self::GREEN.';font-size:11px;font-weight:600;padding:2px 6px;border-radius:4px;margin-left:6px">JESZCZE TANIEJ</span>';
            }
            if ($e['low'] !== null && $e['price'] !== null && $e['price'] <= $e['low']) {
                $badge .= '<span style="background:#fef9c3;color:#854d0e;font-size:11px;font-weight:600;padding:2px 6px;border-radius:4px;margin-left:6px">MINIMUM HISTORYCZNE</span>';
            }
            $title = $e['url'] !== null
                ? '<a href="'.$h($e['url']).'" style="color:#111827;text-decoration:none">'.$h($e['title']).'</a>'
                : $h($e['title']);
            $out .= '<div style="background:#fff;border:1px solid #e5e7eb;border-left:4px solid '.$accent.';border-radius:8px;padding:10px 12px;margin:0 0 8px">'
                .'<div style="font-size:15px;font-weight:600">'.$title.$badge.'</div>'
                .'<div style="margin-top:4px;font-size:15px"><strong style="color:'.self::GREEN.'">'.$h(self::money($e['price'])).'</strong>'
                .($e['regular'] !== null && $e['regular'] > (int) $e['price'] ? ' <s style="color:'.self::MUTED.'">'.$h(self::money($e['regular'])).'</s>' : '')
                .($e['cut'] > 0 ? ' <span style="font-weight:600">-'.$e['cut'].'%</span>' : '')
                .($e['shop'] !== null ? ' <span style="color:'.self::MUTED.'">· '.$h($e['shop']).'</span>' : '').'</div>'
                .'<div style="margin-top:4px;font-size:12px;color:'.self::MUTED.'">'.$h(implode(' · ', $this->details($e, $new))).'</div>'
                .'</div>';
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return list<string>
     */
    private function details(array $e, bool $new): array
    {
        $d = [];
        if ($new && ($e['kind'] ?? null) === 'cheaper') {
            $d[] = 'było '.self::money($e['previous']);
        }
        if (! $new) {
            $d[] = 'od '.self::days($e['days']);
            if ($e['first'] !== $e['price']) {
                $d[] = 'na początku '.self::money($e['first']);
            }
        }
        if ($e['low'] !== null) {
            $d[] = 'minimum historyczne '.self::money($e['low']);
        }
        $d[] = 'próg: '.$this->rule($e);
        if ($e['voucher'] !== null && $e['voucher'] !== '') {
            $d[] = 'kod '.$e['voucher'];
        }

        return $d;
    }

    /** @param array<string, mixed> $e */
    private function rule(array $e): string
    {
        $rule = $e['rule'] ?? $this->settings['rule'];
        $value = $e['rule'] !== null ? $e['ruleValue'] : null;

        return match ($rule) {
            'pct' => 'rabat ≥ '.($value ?? $this->settings['cut']).'%',
            'low' => 'minimum historyczne',
            'amt' => 'cena ≤ '.self::money($value),
            default => '?',
        };
    }

    private function dateLine(): string
    {
        $months = [1 => 'stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];

        return (int) $this->now->format('j').' '.$months[(int) $this->now->format('n')].' '.$this->now->format('Y, H:i');
    }

    private function staleText(): string
    {
        return $this->staleSince === ''
            ? 'Ceny nie zostały jeszcze ani razu sprawdzone.'
            : 'Ostatnie udane sprawdzenie: '.date('j.m.Y H:i', (int) strtotime($this->staleSince)).'. Sprawdź data/scheduled.log na serwerze.';
    }

    public static function money(?int $cents): string
    {
        return $cents === null ? '–' : number_format($cents / 100, 2, ',', ' ').' zł';
    }

    private static function days(int $n): string
    {
        return $n === 0 ? 'dziś' : self::plural($n, 'dnia', 'dni', 'dni');
    }

    private static function duration(int $n): string
    {
        return $n === 0 ? 'mniej niż dzień' : self::plural($n, 'dzień', 'dni', 'dni');
    }

    private static function plural(int $n, string $one, string $few, string $many): string
    {
        $form = $n === 1 ? $one : (in_array($n % 10, [2, 3, 4], true) && ! in_array($n % 100, [12, 13, 14], true) ? $few : $many);

        return $n.' '.$form;
    }
}
