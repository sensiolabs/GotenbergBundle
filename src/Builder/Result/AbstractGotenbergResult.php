<?php

namespace Sensiolabs\GotenbergBundle\Builder\Result;

use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

abstract class AbstractGotenbergResult
{
    private const ERROR_BODY_MAX_LENGTH = 4096;

    private int $statusCode;

    /**
     * @var array<string, array<string>>
     */
    private array $headers;

    private bool $executed = false;

    private ClientException|null $exception = null;

    abstract protected function getResponse(): ResponseInterface;

    public function getStatusCode(): int
    {
        $this->ensureExecution();

        return $this->statusCode;
    }

    /**
     * @return array<string, array<string>>
     */
    public function getHeaders(): array
    {
        $this->ensureExecution();

        return $this->headers;
    }

    /**
     * Version of the Gotenberg server that handled the request, as sent in the `Gotenberg-Version` response header.
     * Returns null when the header is missing (Gotenberg < 8.39).
     */
    public function getGotenbergVersion(): string|null
    {
        return $this->getHeaders()['gotenberg-version'][0] ?? null;
    }

    protected function ensureExecution(): void
    {
        if (null !== $this->exception) {
            throw $this->exception;
        }

        if ($this->executed) {
            return;
        }

        try {
            $this->statusCode = $this->getResponse()->getStatusCode();
            $this->headers = $this->getResponse()->getHeaders();

            if (!\in_array($this->statusCode, [200, 204], true)) {
                throw new ClientException($this->getResponse()->getContent(false), $this->statusCode);
            }
        } catch (ClientException $e) {
            throw $this->exception = $e;
        } catch (HttpExceptionInterface $e) {
            throw $this->exception = new ClientException($this->getErrorMessage($e), $e->getCode(), $e);
        } catch (ExceptionInterface $e) {
            throw $this->exception = new ClientException($e->getMessage(), $e->getCode(), $e);
        } finally {
            $this->executed = true;
        }
    }

    /**
     * Gotenberg explains business errors (400, 403, 409…) in a plain-text body:
     * append it to the HttpClient message, which keeps the status code and URL.
     */
    private function getErrorMessage(HttpExceptionInterface $exception): string
    {
        $message = $exception->getMessage();

        try {
            $response = $exception->getResponse();
            if (!str_starts_with(strtolower($response->getHeaders(false)['content-type'][0] ?? ''), 'text/plain')) {
                return $message;
            }

            $content = trim($response->getContent(false));
        } catch (ExceptionInterface) {
            return $message;
        }

        if ('' === $content) {
            return $message;
        }

        if (\strlen($content) > self::ERROR_BODY_MAX_LENGTH) {
            // Never end on a split multi-byte character.
            $content = preg_replace('/[\xC0-\xFF][\x80-\xBF]{0,2}$/', '', substr($content, 0, self::ERROR_BODY_MAX_LENGTH)).'…';
        }

        return rtrim($message, '.').': '.$content;
    }
}
