<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use Core\Controller;
use Core\Database\Connection;
use Core\Request;
use Core\Response;

/**
 * WHY: Session auth demo. POST /login verifies credentials + starts session;
 * POST /logout clears it. A protected route uses AuthMiddleware.
 */
final class AuthController extends Controller
{
    public function __construct(private readonly Connection $db) {}

    public function login(Request $request): Response
    {
        \start_secure_session();

        $email = (string) $request->input('email', '');
        $password = (string) $request->input('password', '');

        $user = User::verifyCredentials($email, $password, $this->db);

        if ($user === null) {
            $_SESSION['_flash']['error'] = 'Invalid credentials.';
            return $this->redirect('/users/create'); // simple fallback view
        }

        // Session fixation protection.
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['_flash']['success'] = 'Logged in.';

        return $this->redirect('/');
    }

    public function logout(): Response
    {
        \start_secure_session();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();

        return $this->redirect('/');
    }

    /** Protected route example. */
    public function dashboard(): Response
    {
        \start_secure_session();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $user = $userId > 0 ? User::find($userId, $this->db) : null;

        return $this->json(['data' => ['user' => $user, 'message' => 'You are authenticated.']]);
    }
}
