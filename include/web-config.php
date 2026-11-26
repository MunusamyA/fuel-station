<?php
declare(strict_types=1);

require_once __DIR__ . '/environment.php';

try {
    load_environment_file(APP_ROOT . '/.env');
} catch (AppConfigurationException $exception) {
    // Allow setup/login pages to render useful defaults before .env exists.
    if (is_file(APP_ROOT . '/.env.example')) {
        load_environment_file(APP_ROOT . '/.env.example');
    } else {
        throw $exception;
    }
}

function web_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function app_name(): string
{
    return trim((string) env_value('APP_NAME', 'Fuel Station ERP')) ?: 'Fuel Station ERP';
}

function app_short_name(): string
{
    $value = trim((string) env_value('APP_SHORT_NAME', 'FSERP'));
    return $value !== '' ? $value : 'FSERP';
}

function app_subtitle(): string
{
    return trim((string) env_value('APP_SUBTITLE', 'Fuel Station Management Platform'));
}

function theme_css_path(): string
{
    return APP_ROOT . '/assets/css/style.css';
}

/** Read one literal CSS variable from the single customer-editable theme.css. */
function theme_css_default_variable(string $variable, string $fallback = ''): string
{
    static $css = null;
    if ($css === null) {
        $path = theme_css_path();
        $css = is_file($path) ? (string) file_get_contents($path) : '';
    }

    $pattern = '/(?:^|[;{\s])' . preg_quote($variable, '/') . '\s*:\s*(#[0-9a-fA-F]{6})\s*;/m';
    if ($css !== '' && preg_match($pattern, $css, $matches) === 1) {
        return strtolower($matches[1]);
    }
    return $fallback;
}

function app_theme_color(): string
{
    static $platformColor = null;

    if (is_string($platformColor)) {
        return $platformColor;
    }

    $platformColor = theme_css_default_variable('--primary', '#2563eb');

    try {
        // Web pages render before authentication: platform database default only.
        // The authenticated branch value is applied by theme.js after API auth.
        require_once __DIR__ . '/database.php';
        require_once __DIR__ . '/theme.php';
        $platformColor = theme_load(null)['theme_color'];
    } catch (Throwable $exception) {
        error_log('Web theme fallback: ' . $exception->getMessage());
    }

    return $platformColor;
}

function frontend_config(): array
{
    return [
        'appName' => app_name(),
        'appShortName' => app_short_name(),
        'appSubtitle' => app_subtitle(),
        'appKey' => application_key(),
        'uiTheme' => 'theme-css',
        'defaultThemeColor' => app_theme_color(),
    ];
}

function render_frontend_config_script(): void
{
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">';
    echo '<script src="https://cdn.tailwindcss.com"></script>';
    echo '<script>tailwind.config={prefix:"tw-",corePlugins:{preflight:false}};</script>';
    echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" defer></script>';
    echo '<script>window.STARTER_CONFIG=' . json_encode(
        frontend_config(),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) . ';document.documentElement.style.setProperty("--primary",' . json_encode(app_theme_color()) . ');</script>';
}
