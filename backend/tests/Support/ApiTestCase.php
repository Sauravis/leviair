<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use JsonException;
use Leviair\Kernel;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Mail\InMemoryMailer;
use Leviair\Shared\Mail\Mailer;
use Leviair\Tickets\Service\AttachmentStorage;
use Leviair\Worker\Worker;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;

/**
 * Ejecuta la aplicación Slim en proceso con peticiones PSR-7 (sin servidor HTTP),
 * como un navegador: guarda las cookies entre peticiones y envía el token CSRF.
 *
 * Comparte la conexión (y la transacción) de la prueba, y fija el reloj y el correo.
 */
abstract class ApiTestCase extends DatabaseTestCase
{
    protected FrozenClock $clock;
    protected InMemoryMailer $mailer;
    protected string $clientIp = '203.0.113.10';
    /** Adjuntos de la prueba: directorio temporal propio, que se borra al terminar. */
    protected string $uploadsDirectory;

    /** @var array<string, string> */
    private array $cookies = [];
    private ?string $csrfToken = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock();
        $this->mailer = new InMemoryMailer();
        $this->cookies = [];
        $this->csrfToken = null;
        $this->uploadsDirectory = sys_get_temp_dir() . '/leviair-uploads-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploadsDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->uploadsDirectory)) {
            rmdir($this->uploadsDirectory);
        }
        parent::tearDown();
    }

    /**
     * @param array<array-key, mixed>|null $body              cuerpo JSON
     * @param array<string, string>        $headers
     * @param array<string, mixed>         $containerOverrides
     */
    protected function request(string $method, string $path, ?array $body = null, array $headers = [], array $containerOverrides = []): ResponseInterface
    {
        $uri = parse_url($path);
        $request = (new ServerRequestFactory())
            ->createServerRequest($method, $path, ['REMOTE_ADDR' => $this->clientIp])
            ->withHeader('Accept', 'application/json')
            ->withCookieParams($this->cookies);

        if (isset($uri['query'])) {
            parse_str($uri['query'], $query);
            $request = $request->withQueryParams($query);
        }

        if ($body !== null) {
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
            $request = $request->withHeader('Content-Type', 'application/json');
        }

        if ($this->csrfToken !== null && !in_array($method, ['GET', 'HEAD'], true)) {
            $request = $request->withHeader('X-CSRF-Token', $this->csrfToken);
        }

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->dispatch($request, $containerOverrides);
    }

    /**
     * Sube un archivo como lo haría el navegador (multipart/form-data), con la sesión y el token CSRF.
     */
    protected function upload(string $path, string $filename, string $contents, string $field = 'file'): ResponseInterface
    {
        $temporary = tempnam(sys_get_temp_dir(), 'upl');
        self::assertIsString($temporary);
        file_put_contents($temporary, $contents);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', $path, ['REMOTE_ADDR' => $this->clientIp])
            ->withHeader('Accept', 'application/json')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=leviair')
            ->withCookieParams($this->cookies)
            ->withUploadedFiles([$field => new UploadedFile($temporary, $filename, 'application/octet-stream', strlen($contents), UPLOAD_ERR_OK)]);

        if ($this->csrfToken !== null) {
            $request = $request->withHeader('X-CSRF-Token', $this->csrfToken);
        }

        return $this->dispatch($request, []);
    }

    /**
     * @param array<string, mixed> $containerOverrides
     */
    private function dispatch(ServerRequestInterface $request, array $containerOverrides): ResponseInterface
    {
        $response = Kernel::create($this->overrides() + $containerOverrides)->handle($request);

        $this->storeCookies($response);

        return $response;
    }

    /**
     * Servicios compartidos con la prueba: conexión (y transacción), reloj, correo y adjuntos.
     *
     * @return array<string, mixed>
     */
    protected function overrides(): array
    {
        return [
            PDO::class => $this->pdo,
            Clock::class => $this->clock,
            Mailer::class => $this->mailer,
            AttachmentStorage::class => new AttachmentStorage($this->uploadsDirectory),
        ];
    }

    /**
     * Ejecuta el worker como lo haría el servicio de Docker: procesa la cola (correo)
     * y, si se pide, todas las tareas periódicas (SLA, cierre automático, limpieza).
     */
    protected function runWorker(bool $tasks = false): void
    {
        $worker = Kernel::container($this->overrides())->get(Worker::class);
        self::assertInstanceOf(Worker::class, $worker);

        if ($tasks) {
            $worker->runDueTasks(force: true);
        }
        $worker->processJobs(PHP_INT_MAX);
    }

    /**
     * @return array<string, mixed> el usuario de la respuesta
     */
    protected function loginAs(string $email, string $password = self::PASSWORD): array
    {
        $response = $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        $data = $this->data($response);
        self::assertIsString($data['csrfToken']);
        $this->csrfToken = $data['csrfToken'];
        self::assertIsArray($data['user']);

        /** @var array<string, mixed> */
        return $data['user'];
    }

    /**
     * Crea un usuario con el rol indicado e inicia sesión con él.
     */
    protected function actingAs(string $role): int
    {
        $id = $this->createUser($role);
        $this->loginAs($this->emailOf($id));

        return $id;
    }

    /**
     * Instantánea del "navegador" (cookies y CSRF), para simular varias sesiones.
     *
     * @return array{cookies: array<string, string>, csrf: string|null}
     */
    protected function browser(): array
    {
        return ['cookies' => $this->cookies, 'csrf' => $this->csrfToken];
    }

    /**
     * @param array{cookies: array<string, string>, csrf: string|null} $browser
     */
    protected function useBrowser(array $browser): void
    {
        $this->cookies = $browser['cookies'];
        $this->csrfToken = $browser['csrf'];
    }

    protected function newBrowser(): void
    {
        $this->useBrowser(['cookies' => [], 'csrf' => null]);
    }

    protected function forgetCsrfToken(): void
    {
        $this->csrfToken = null;
    }

    protected function sessionCookie(): ?string
    {
        return $this->cookies['leviair_test_sid'] ?? null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function json(ResponseInterface $response): array
    {
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));

        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function data(ResponseInterface $response): array
    {
        $data = $this->json($response)['data'] ?? null;
        self::assertIsArray($data);

        return $data;
    }

    protected function assertError(ResponseInterface $response, int $status, string $code): void
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        $error = $this->json($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertSame($code, $error['code']);
    }

    protected function assertFieldError(ResponseInterface $response, string $field): void
    {
        $this->assertError($response, 422, 'validation_error');
        $error = $this->json($response)['error'];
        self::assertIsArray($error);
        self::assertIsArray($error['details']);
        self::assertIsArray($error['details']['fields']);
        self::assertArrayHasKey($field, $error['details']['fields'], (string) $response->getBody());
    }

    private function storeCookies(ResponseInterface $response): void
    {
        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$pair] = explode(';', $header, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if ($value === '' || str_contains(strtolower($header), 'max-age=0')) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
    }
}
