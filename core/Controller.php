<?php

declare(strict_types=1);

namespace Core;

/**
 * WHY: Base controller. Children get view(), json(), redirect() helpers and
 * can receive dependencies via constructor injection from the Container.
 */
abstract class Controller
{
    protected ?Request $request = null;

    public function setRequest(Request $request): void
    {
        $this->request = $request;
    }

    protected function request(): Request
    {
        return $this->request ?? Request::fromGlobals();
    }

    /**
     * Render a template inside a layout.
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $template, array $data = [], string $layout = 'layouts/main'): Response
    {
        $html = (new View())->render($template, $data, $layout);
        return Response::html($html);
    }

    /**
     * Render a template fragment without a layout (partial).
     *
     * @param array<string, mixed> $data
     */
    protected function viewPartial(string $template, array $data = []): Response
    {
        $html = (new View())->renderPartial($template, $data);
        return Response::html($html);
    }

    /** @param array<string, mixed> $data */
    protected function json(mixed $data, int $status = Response::OK, array $headers = []): Response
    {
        return Response::json($data, $status, $headers);
    }

    protected function redirect(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }

    protected function back(): Response
    {
        $referer = (string) $this->request()->header('referer', '/');
        return Response::redirect($referer !== '' ? $referer : '/');
    }

    protected function noContent(): Response
    {
        return Response::noContent();
    }
}
