#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/app/Admin/Resources"
RESOURCE="$WORK/app/Admin/Resources/GatewayResource.php"
cat > "$RESOURCE" <<'PHP'
<?php
class ChildContainer {
    public bool $filled = false;
    public function getChildComponentContainer(): self { return $this; }
    public function fill(): void { $this->filled = true; }
}
class ComponentContainer {
    public function __construct(private ?ChildContainer $settings) {}
    public function getComponent(string $name): ?ChildContainer { return $name === 'settings' ? $this->settings : null; }
}
class Select {
    private Closure $callback;
    public function __construct(private ComponentContainer $container) {}
    public function getContainer(): ComponentContainer { return $this->container; }
    public function afterStateUpdated(Closure $callback): self { $this->callback = $callback; return $this; }
    public function update(): void { ($this->callback)($this); }
}
class GatewayResource {
    public function selector(ComponentContainer $container): Select {
        return (new Select($container))
            ->afterStateUpdated(fn (Select $component) => $component
                        ->getContainer()
                        ->getComponent('settings')
                        ->getChildComponentContainer()
                        ->fill());
    }
}
PHP

php "$ROOT/tools/paymenter-guided-gateway.php" "$WORK"
php -l "$RESOURCE"
php -r '
require $argv[1];
$resource = new GatewayResource();
$resource->selector(new ComponentContainer(null))->update();
$settings = new ChildContainer();
$resource->selector(new ComponentContainer($settings))->update();
if (!$settings->filled) { throw new RuntimeException("Existing settings container was not filled"); }
echo "Guided gateway settings callback passed (missing container is safe; present container is filled).\\n";
' "$RESOURCE"
cp "$RESOURCE" "$WORK/patched.php"
php "$ROOT/tools/paymenter-guided-gateway.php" "$WORK"
cmp "$RESOURCE" "$WORK/patched.php"
