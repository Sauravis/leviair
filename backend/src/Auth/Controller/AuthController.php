<?php

declare(strict_types=1);

namespace Leviair\Auth\Controller;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Auth\Service\AuthService;
use Leviair\Auth\Service\PasswordResetService;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Session\SessionManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class AuthController
{
    public function __construct(
        private AuthService $auth,
        private PasswordResetService $passwordResets,
        private SessionManager $session,
    ) {}

    /** POST /auth/login */
    public function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = Input::fromRequest($request);
        $email = $input->email('email');
        $password = $input->rawString('password');
        $input->validate();
        assert($email !== null && $password !== null);

        $result = $this->auth->login($email, $password, ClientContext::fromRequest($request));

        return JsonResponder::send($response, [
            'data' => ['user' => $result['user']->toArray(), 'csrfToken' => $result['csrfToken']],
        ]);
    }

    /** GET /auth/me */
    public function me(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->session->get(AuthService::KEY_CSRF_TOKEN);

        return JsonResponder::send($response, [
            'data' => ['user' => CurrentUser::from($request)->toArray(), 'csrfToken' => is_string($token) ? $token : null],
        ]);
    }

    /** POST /auth/logout */
    public function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->auth->logout(CurrentUser::from($request), ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }

    /** PUT /auth/password */
    public function changePassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = Input::fromRequest($request);
        $current = $input->rawString('currentPassword');
        $new = $input->rawString('newPassword');
        $input->validate();
        assert($current !== null && $new !== null);

        $this->auth->changePassword(CurrentUser::from($request), $current, $new, ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }

    /** POST /auth/password/forgot */
    public function forgotPassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = Input::fromRequest($request);
        $email = $input->email('email');
        $input->validate();
        assert($email !== null);

        $this->passwordResets->request($email, ClientContext::fromRequest($request));

        return JsonResponder::send($response, [
            'data' => ['message' => 'Si el correo pertenece a una cuenta activa, recibirás un enlace para restablecer la contraseña.'],
        ], 202);
    }

    /** POST /auth/password/reset */
    public function resetPassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = Input::fromRequest($request);
        $token = $input->string('token', 64);
        $password = $input->rawString('password');
        $input->validate();
        assert($token !== null && $password !== null);

        $this->passwordResets->reset($token, $password, ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }
}
