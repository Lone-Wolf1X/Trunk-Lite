<?php
declare(strict_types=1);

/**
 * Seasonal visual effects: catalogue + schedule resolution.
 * Schedules are stored in Asia/Kathmandu local time.
 */

function seasonal_effect_types(): array
{
    return [
        'snow'      => ['label' => 'Hiunde Winter Snowfall',   'icon' => 'bi-snow',            'hint' => 'Realistic layered snow that settles and melts on buttons & cards'],
        'valentine' => ['label' => 'Valentine Hearts & Petals', 'icon' => 'bi-heart-fill',      'hint' => 'Glowing floating hearts, falling rose petals, tap heart-burst'],
        'spring'    => ['label' => 'Basanta Spring Blossoms',  'icon' => 'bi-flower1',         'hint' => 'Laligurans & cherry petals drifting and settling'],
        'holi'      => ['label' => 'Holi Colours',             'icon' => 'bi-palette-fill',    'hint' => 'Soft colour-powder bursts (gulal) across the page'],
        'summer'    => ['label' => 'Grishma Summer Sun',       'icon' => 'bi-brightness-high', 'hint' => 'Warm sun glow with slowly turning rays and light motes'],
        'monsoon'   => ['label' => 'Barkha Monsoon Rain',      'icon' => 'bi-cloud-rain-heavy','hint' => 'Angled rain with splashes and wet glossy edges'],
        'autumn'    => ['label' => 'Sharad Autumn Leaves',     'icon' => 'bi-tree',            'hint' => 'Tumbling orange leaves that rest on components'],
        'dashain'   => ['label' => 'Dashain Kites (Changa)',   'icon' => 'bi-wind',            'hint' => 'Colourful kites swaying in the sky + falling leaves'],
        'tihar'     => ['label' => 'Tihar Lights (Diyo)',      'icon' => 'bi-stars',           'hint' => 'Rising diyo glows, sparkles and small fireworks'],
        'new_year'  => ['label' => 'New Year Confetti',        'icon' => 'bi-balloon-fill',    'hint' => 'Confetti shower with firework bursts'],
    ];
}

function seasonal_now_ktm(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d H:i:s');
}

/**
 * Returns the effect config to render, or null when nothing should play.
 * Order: admin preview (?effect_preview=) > master switch > manual override > date schedule.
 */
function active_seasonal_effect(): ?array
{
    static $resolved = false;
    static $result = null;
    if ($resolved) {
        return $result;
    }
    $resolved = true;
    $types = seasonal_effect_types();

    $preview = (string) ($_GET['effect_preview'] ?? '');
    if ($preview !== '' && isset($types[$preview]) && function_exists('is_admin') && is_admin()) {
        return $result = ['type' => $preview, 'intensity' => 'medium', 'accumulate' => true, 'mobile' => true, 'name' => 'Preview'];
    }

    if (setting('seasonal_effects_enabled', '1') !== '1') {
        return $result = null;
    }

    $override = setting('seasonal_override', 'auto');
    if ($override !== 'auto' && isset($types[$override])) {
        return $result = ['type' => $override, 'intensity' => 'medium', 'accumulate' => true, 'mobile' => true, 'name' => $types[$override]['label']];
    }

    try {
        $stmt = db()->prepare(
            'SELECT name, effect_type, intensity, accumulate, show_on_mobile
             FROM seasonal_effects
             WHERE is_active = 1 AND start_at <= ? AND end_at >= ?
             ORDER BY priority DESC, start_at DESC
             LIMIT 1'
        );
        $now = seasonal_now_ktm();
        $stmt->execute([$now, $now]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        $row = false;
    }
    if (!$row || !isset($types[$row['effect_type']])) {
        return $result = null;
    }

    return $result = [
        'type'       => (string) $row['effect_type'],
        'intensity'  => (string) $row['intensity'],
        'accumulate' => (bool) $row['accumulate'],
        'mobile'     => (bool) $row['show_on_mobile'],
        'name'       => (string) $row['name'],
    ];
}
