<?php

declare(strict_types=1);

namespace OCP {
    interface IRequest {}
    interface IConfig {
        public function setAppValue(string $app, string $key, string $value): void;
        public function deleteAppValue(string $app, string $key): void;
    }
    interface IURLGenerator {
        public function linkToRoute(string $route, array $parameters): string;
    }
}
namespace OCP\AppFramework {
    class Controller {
        public function __construct(string $appName, \OCP\IRequest $request) {}
    }
}
namespace OCP\AppFramework\Http {
    class RedirectResponse {
        public function __construct(string $url) {}
    }
}
namespace {
    require_once __DIR__ . '/../lib/Controller/AdminsettingsController.php';

    use OCA\E621Tags\Controller\AdminsettingsController;

    class TestSettings implements \OCP\IConfig {
        public array $values = [
            'e621_token' => 'saved-first-token',
            'e6ai_token' => 'saved-second-token',
        ];

        public function setAppValue(string $app, string $key, string $value): void {
            $this->values[$key] = $value;
        }

        public function deleteAppValue(string $app, string $key): void {
            unset($this->values[$key]);
        }
    }

    $config = new TestSettings();
    $controller = new AdminsettingsController(
        new class implements \OCP\IRequest {},
        $config,
        new class implements \OCP\IURLGenerator {
            public function linkToRoute(string $route, array $parameters): string {
                return '/settings';
            }
        },
    );

    $controller->save('first', '', 'second', '');

    if ($config->values['e621_token'] !== 'saved-first-token' || $config->values['e6ai_token'] !== 'saved-second-token') {
        throw new RuntimeException('An empty token must preserve saved credentials.');
    }
    echo "[PASS] Empty token fields preserve stored tokens\n";

    $controller->save('first', 'new-token', 'second', '', clearE6aiToken: true);

    if ($config->values['e621_token'] !== 'new-token' || isset($config->values['e6ai_token'])) {
        throw new RuntimeException('Replacement or explicit removal failed.');
    }
    echo "[PASS] Tokens can be replaced and explicitly removed\n";

    echo "Settings controller test: OK\n";
}
