<?php

declare(strict_types=1);

use App\Kernel;

$projectDir = dirname(__DIR__);
if (!is_file($projectDir.'/.env') && !is_file($projectDir.'/.env.local.php')) {
    $_SERVER['APP_RUNTIME_OPTIONS'] = array_merge(
        \is_array($_SERVER['APP_RUNTIME_OPTIONS'] ?? null) ? $_SERVER['APP_RUNTIME_OPTIONS'] : [],
        ['disable_dotenv' => true],
    );
}

require_once $projectDir.'/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    return new Kernel((string) $context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
