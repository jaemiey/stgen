<?php

declare(strict_types=1);

/** @var string $pageView */
/** @var string $activeNav */
$activeNav = $activeNav ?? '';
$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'route' => '/'],
    ['key' => 'templates', 'label' => 'Templates', 'icon' => 'templates', 'route' => '/templates'],
    ['key' => 'template', 'label' => 'New Template', 'icon' => 'template', 'route' => '/templates/new'],
    ['key' => 'batch', 'label' => 'Create Batch & Email', 'icon' => 'batch', 'route' => '/batch'],
    ['key' => 'jobs', 'label' => 'Saved Jobs', 'icon' => 'jobs', 'route' => '/jobs'],
    ['key' => 'generated', 'label' => 'Generated Files', 'icon' => 'generated', 'route' => '/generated-files'],
    ['key' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'route' => '/settings'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= app_xml($pageTitle ?? 'PMDIUC STGEN') ?></title>
    <link rel="stylesheet" href="<?= app_asset('assets/css/app.css') ?>">
</head>
<body>
    <div class="app-shell" data-shell>
        <aside class="app-sidebar">
            <div class="sidebar-brand">
                <span class="logo">PM</span>
                <div class="sidebar-brand-copy">
                    <strong>PMDIUC STGEN</strong>
                    <span>Document tools</span>
                </div>
                <button class="sidebar-toggle" type="button" aria-label="Toggle menu" aria-expanded="true" data-sidebar-toggle>&lt;</button>
            </div>

            <div class="sidebar-section-label">Menu</div>
            <nav class="sidebar-nav" aria-label="Primary">
                <?php foreach ($navItems as $item): ?>
                    <a class="nav-item nav-item-<?= app_xml((string) $item['icon']) ?> <?= $activeNav === $item['key'] ? 'is-active' : '' ?>" href="<?= app_url($item['route']) ?>">
                        <span class="nav-icon nav-icon-<?= app_xml((string) $item['icon']) ?>" aria-hidden="true"></span>
                        <span class="nav-label"><?= app_xml($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-spacer"></div>

            <div class="sidebar-profile-card">
                <div class="sidebar-avatar">LA</div>
                <div class="sidebar-profile-copy">
                    <strong>Local Admin</strong>
                    <span>Studio Manager</span>
                </div>
            </div>
        </aside>

        <div class="app-main">
            <div class="app-content">
                <?php include $pageView; ?>
            </div>
        </div>
    </div>
    <div class="toast-stack" id="toast-stack" aria-live="polite" aria-atomic="true"></div>
    <script>
    (function () {
        const shell = document.querySelector('[data-shell]');
        const toggle = document.querySelector('[data-sidebar-toggle]');
        const toastStack = document.getElementById('toast-stack');
        if (!shell || !toggle) {
            return;
        }

        const storageKey = 'stgen-sidebar-collapsed';

        function applyCollapsed(collapsed) {
            shell.classList.toggle('is-sidebar-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            toggle.textContent = collapsed ? '>' : '<';
        }

        applyCollapsed(window.localStorage.getItem(storageKey) === '1');

        toggle.addEventListener('click', () => {
            const collapsed = !shell.classList.contains('is-sidebar-collapsed');
            applyCollapsed(collapsed);
            window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
        });

        let toastSeed = 0;

        function removeToast(toast) {
            if (!toast || !toast.parentNode) {
                return;
            }
            toast.classList.add('is-leaving');
            window.setTimeout(() => {
                toast.remove();
            }, 220);
        }

        window.STGEN = Object.assign({}, window.STGEN, {
            toast(message, type = 'info', options = {}) {
                if (!toastStack || !message) {
                    return;
                }
                const toast = document.createElement('div');
                const duration = Number(options.duration || 2800);
                toastSeed += 1;
                toast.className = `toast toast-${type}`;
                toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
                toast.dataset.toastId = String(toastSeed);
                const indicator = document.createElement('div');
                indicator.className = 'toast-indicator';
                indicator.setAttribute('aria-hidden', 'true');
                const copy = document.createElement('div');
                copy.className = 'toast-copy';
                copy.textContent = String(message);
                const close = document.createElement('button');
                close.className = 'toast-close';
                close.type = 'button';
                close.setAttribute('aria-label', 'Dismiss');
                close.textContent = '×';
                close.addEventListener('click', () => removeToast(toast));
                toast.appendChild(indicator);
                toast.appendChild(copy);
                toast.appendChild(close);
                toastStack.appendChild(toast);
                window.setTimeout(() => toast.classList.add('is-visible'), 10);
                window.setTimeout(() => removeToast(toast), Math.max(1200, duration));
            },
        });
    })();
    </script>
</body>
</html>
