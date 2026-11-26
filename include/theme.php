<?php
declare(strict_types=1);

/**
 * Single-color runtime theme.
 *
 * Only one database setting is stored:
 *   app_settings.setting_key = theme_color
 *
 * assets/css/style.css keeps the default literal --primary value.
 * All other brand shades/components derive from --primary in CSS.
 */

function theme_definition(): array
{
    return [
        'theme_color' => [
            'css' => '--primary',
            'label' => 'Theme Color',
            'group' => 'Brand',
        ],
    ];
}

function theme_css_file_contents(): string
{
    static $css = null;

    if ($css !== null) {
        return $css;
    }

    $path = APP_ROOT . '/assets/css/style.css';
    if (!is_file($path)) {
        throw new RuntimeException('Theme file assets/css/style.css is missing.');
    }

    $css = (string) file_get_contents($path);
    return $css;
}

function theme_css_hex(string $variable): string
{
    $css = theme_css_file_contents();
    $pattern = '/(?:^|[;{\s])' . preg_quote($variable, '/') . '\s*:\s*(#[0-9a-fA-F]{6})\s*;/m';

    if (preg_match($pattern, $css, $matches) !== 1) {
        throw new RuntimeException(
            'Theme variable ' . $variable . ' must contain a literal 6-digit HEX value in assets/css/style.css.'
        );
    }

    return strtolower($matches[1]);
}

function theme_default_color(): string
{
    try {
        return theme_css_hex('--primary');
    } catch (Throwable $exception) {
        return '#2563eb';
    }
}

function theme_normalize_hex($value): ?string
{
    $value = strtoupper(trim((string) $value));

    if (preg_match('/^#[0-9A-F]{6}$/', $value) === 1) {
        return strtolower($value);
    }

    if (preg_match('/^#[0-9A-F]{3}$/', $value) === 1) {
        return '#' . strtolower(
            $value[1] . $value[1] .
            $value[2] . $value[2] .
            $value[3] . $value[3]
        );
    }

    return null;
}

/**
 * Read the most recent theme_color value for EXACTLY ONE scope.
 * An invalid/missing value returns null and must not block fallback.
 */
function theme_color_for_scope($branchId = null): ?string
{
    try {
        if ($branchId === null) {
            $stmt = db()->prepare(
                "SELECT setting_value FROM app_settings
                 WHERE branch_id IS NULL AND setting_key = 'theme_color'
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute();
        } else {
            $stmt = db()->prepare(
                "SELECT setting_value FROM app_settings
                 WHERE branch_id = :branch_id AND setting_key = 'theme_color'
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([':branch_id' => (int) $branchId]);
        }

        $value = $stmt->fetchColumn();
        return $value === false ? null : theme_normalize_hex($value);
    } catch (Throwable $exception) {
        error_log('Theme scope lookup failed: ' . $exception->getMessage());
        return null;
    }
}

/**
 * EVERY authenticated page uses the SAME priority:
 *   1. logged-in user's branch theme_color (valid HEX only)
 *   2. Platform Default theme_color (branch_id IS NULL)
 *   3. CSS --primary / #2563EB fallback
 *
 * A platform user with no branch uses steps 2 -> 3.
 * Only one DB setting_key is used: theme_color.
 */
function theme_load($branchId = null): array
{
    $branchId = is_numeric($branchId) && (int) $branchId > 0
        ? (int) $branchId
        : null;

    $color = null;
    $source = 'theme.css';

    if ($branchId !== null) {
        $color = theme_color_for_scope($branchId);
        if ($color !== null) {
            $source = 'branch';
        }
    }

    if ($color === null) {
        $color = theme_color_for_scope(null);
        if ($color !== null) {
            $source = 'platform';
        }
    }

    if ($color === null) {
        $color = theme_default_color();
    }

    return [
        'preset' => 'single',
        'preset_source' => $source,
        'source' => $source,
        'theme_color' => $color,
        'values' => ['theme_color' => $color],
        'sources' => ['theme_color' => $source],
        'css_variables' => ['--primary' => $color],
    ];
}

function theme_fields_payload(array $loaded): array
{
    $color = theme_normalize_hex(
        $loaded['theme_color']
            ?? ($loaded['values']['theme_color'] ?? theme_default_color())
    ) ?? theme_default_color();

    return [[
        'key' => 'theme_color',
        'css_variable' => '--primary',
        'label' => 'Theme Color',
        'group' => 'Brand',
        'default' => theme_default_color(),
        'value' => $color,
        'source' => $loaded['source']
            ?? ($loaded['sources']['theme_color'] ?? 'theme.css'),
    ]];
}

/* Kept for compatibility with older code. The UI no longer shows presets. */
function theme_presets(): array
{
    return [];
}

function theme_presets_payload(): array
{
    return [];
}

function theme_default_preset(): string
{
    return 'single';
}

function theme_normalize_preset($value): ?string
{
    return 'single';
}

function theme_load_preset($branchId = null): array
{
    $loaded = theme_load($branchId);

    return [
        'preset' => 'single',
        'source' => $loaded['source'],
    ];
}

function theme_defaults(): array
{
    return ['theme_color' => theme_default_color()];
}

function theme_validate_values(array $colors, bool $allowEmpty = false): array
{
    if ($colors === []) {
        if ($allowEmpty) {
            return [];
        }

        json_error('Theme Color is required.', 422, [
            'theme_color' => 'Theme Color is required.',
        ]);
    }

    $raw = $colors['theme_color'] ?? null;
    $normalized = theme_normalize_hex($raw);

    if ($normalized === null) {
        json_error('Enter a valid HEX color such as #2563EB.', 422, [
            'theme_color' => 'Enter a valid HEX color such as #2563EB.',
        ]);
    }

    return ['theme_color' => $normalized];
}

function theme_save_color(string $color, int $userId, $branchId = null): string
{
    $normalized = theme_normalize_hex($color);

    if ($normalized === null) {
        throw new InvalidArgumentException('Enter a valid HEX color such as #2563EB.');
    }

    save_app_setting(
        'theme_color',
        $normalized,
        'Primary application theme color.',
        $userId,
        $branchId
    );

    return $normalized;
}

/* Compatibility helper. */
function theme_save_values(array $colors, int $userId, $branchId = null): array
{
    $clean = theme_validate_values($colors, true);

    if ($clean === []) {
        return [];
    }

    return [
        'theme_color' => theme_save_color(
            $clean['theme_color'],
            $userId,
            $branchId
        ),
    ];
}

/* Compatibility helper. Presets are no longer stored. */
function theme_save_preset(string $preset, int $userId, $branchId = null): string
{
    return 'single';
}

/**
 * Remove current and legacy theme overrides for one scope.
 */
function theme_clear_color_overrides($branchId = null): void
{
    if ($branchId === null) {
        $stmt = db()->prepare(
            "DELETE FROM app_settings
             WHERE branch_id IS NULL
               AND (setting_key = 'theme_color' OR setting_key LIKE 'theme_%')"
        );
        $stmt->execute();
        return;
    }

    $stmt = db()->prepare(
        "DELETE FROM app_settings
         WHERE branch_id = ?
           AND (setting_key = 'theme_color' OR setting_key LIKE 'theme_%')"
    );
    $stmt->execute([(int) $branchId]);
}

function theme_reset_scope(int $userId, $branchId = null): void
{
    theme_clear_color_overrides($branchId);
}
