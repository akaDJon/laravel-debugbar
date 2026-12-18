<?php

declare(strict_types=1);

namespace Fruitcake\LaravelDebugbar;

use DebugBar\HttpDriverInterface;
use Illuminate\Http\Request;
use Illuminate\Session\EncryptedStore;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class LaravelHttpDriver implements HttpDriverInterface
{
    public function __construct(protected Request $request, protected ?Response $response = null) {}

    public function setRequest(Request $request): void
    {
        $this->request = $request;
    }

    public function setResponse(?Response $response): void
    {
        $this->response = $response;
    }

    public function setHeaders(array $headers): void
    {
        if (!is_null($this->response)) {
            $this->response->headers->add($headers);
        }
    }

    public function output(string $content): void
    {
        if (!is_null($this->response)) {
            $existingContent = $this->response->getContent();
            $content = $existingContent ? $existingContent . $content : $content;
            $this->response->setContent($content);
        }
    }

    public function isSessionStarted(): bool
    {
        return true;
    }

    public function setSessionValue(string $name, mixed $value): void
    {
        if ($this->request->hasSession()) {
            $session = $this->request->session();

            if ($value === null) {
                $session->forget($name);
            } else {
                $session->put($name, $value);
            }

            if ($session->isStarted()) {
                $session->save();
            } else {
                // StartSession middleware has already saved and aged flash data before
                // RequestHandled; persist without aging flash data a second time.
                $data = config('session.serialization', 'php') === 'json'
                    ? json_encode($session->all(), JSON_INVALID_UTF8_SUBSTITUTE)
                    : serialize($session->all());

                if ($session instanceof EncryptedStore) {
                    $data = $session->getEncrypter()->encrypt($data);
                }

                $session->getHandler()->write($session->getId(), $data);
            }

            return;
        }

        if ($value !== null) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $cookie = Cookie::make($name, $value, 0);
        if ($this->response) {
            $this->response->headers->setCookie($cookie);
        } else {
            Cookie::queue($cookie);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function hasSessionValue(string $name): bool
    {
        if ($this->request->hasSession()) {
            return $this->request->session()->has($name);
        }

        return $this->request->hasCookie($name);
    }

    /**
     * {@inheritDoc}
     */
    public function getSessionValue(string $name): mixed
    {
        if ($this->request->hasSession()) {
            return $this->request->session()->get($name);
        }

        $value = $this->request->cookie($name);
        if ($value !== null) {
            $value = json_decode($value, true);
        }

        return $value;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteSessionValue(string $name): void
    {
        $this->setSessionValue($name, null);
    }
}
