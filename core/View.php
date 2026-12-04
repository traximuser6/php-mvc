<?php

declare(strict_types=1);

namespace Core;

/**
 * WHY: Plain-PHP templating. Renders a view inside output buffering, then
 * wraps it in a layout. Provides e() escaping. Supports layout + sections.
 * No echo in app logic; View is the only rendering layer.
 */
class View
{
    public function __construct(private string $viewsPath = '') {}

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $content = $this->renderPartial($template, $data);

        if ($layout === null || $layout === '') {
            return $content;
        }

        // Sections captured by views via section()/endSection().
        $sections = self::$sections;
        self::$sections = [];

        $data['content'] = $content;
        $data['sections'] = $sections;

        return $this->renderLayout($layout, $data, $content);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderPartial(string $template, array $data = []): string
    {
        $path = $this->resolvePath($template);
        if (! is_file($path)) {
            throw new \RuntimeException("View not found: {$template} ({$path})");
        }

        $scope = $data;
        ob_start();
        extract($scope, EXTR_SKIP);
        include $path;
        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderLayout(string $layout, array $data, string $content): string
    {
        $path = $this->resolvePath($layout);
        if (! is_file($path)) {
            throw new \RuntimeException("Layout not found: {$layout} ({$path})");
        }

        $scope = $data;
        $scope['content'] = $content;
        ob_start();
        extract($scope, EXTR_SKIP);
        include $path;
        return (string) ob_get_clean();
    }

    private function resolvePath(string $template): string
    {
        $base = $this->viewsPath;
        if ($base === '') {
            $base = \Core\Application::$rootPath . '/app/Views';
        }
        $template = str_replace('.', '/', $template);
        return rtrim($base, '/') . '/' . ltrim($template, '/') . '.php';
    }

    // ---- Sections (lightweight inheritance) ---------------------------

    /** @var array<string, string> */
    private static array $sections = [];

    /** @var array<int, string> */
    private static array $sectionStack = [];

    public static function section(string $name): void
    {
        self::$sectionStack[] = $name;
        ob_start();
    }

    public static function endSection(): void
    {
        $name = array_pop(self::$sectionStack);
        if ($name === null) {
            return;
        }
        $content = (string) ob_get_clean();
        self::$sections[$name] = $content;
    }

    public static function yield(string $name, string $default = ''): string
    {
        return self::$sections[$name] ?? $default;
    }

    public static function stopSection(): void
    {
        self::endSection();
    }
}
