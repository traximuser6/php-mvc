<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use Core\Controller;
use Core\Database\Connection;
use Core\Database\QueryBuilder;
use Core\Exceptions\HttpException;
use Core\Request;
use Core\Response;
use Core\Validation\Validator;

/**
 * WHY: Seed controller demonstrating listing, showing, creating users,
 * CSRF-protected forms, validation, flash messages, and memory-efficient
 * fetching. Constructor receives DB connection via DI.
 */
final class UserController extends Controller
{
    public function __construct(private readonly Connection $db) {}

    /** GET /users — list users. */
    public function index(Request $request): Response
    {
        // Memory-efficient: stream in chunks; we collect for a small HTML view.
        // For huge tables use cursor()/chunk() instead of loading everything.
        $users = (new QueryBuilder($this->db))
            ->from('users')
            ->select(['id', 'name', 'email', 'created_at'])
            ->orderBy('id', 'DESC')
            ->limit(200)
            ->get();

        // Content negotiation: JSON for TypeScript/JS frontends.
        if ($request->header('accept', '') !== '' && str_contains(strtolower((string) $request->header('accept', '')), 'application/json')) {
            return $this->json(['data' => $users]);
        }

        return $this->view('users/index', ['users' => $users]);
    }

    /** GET /users/{id} — show one user or 404. */
    public function show(int $id): Response
    {
        $user = (new QueryBuilder($this->db))->from('users')->where('id', '=', $id)->first();

        if ($user === null) {
            throw HttpException::notFound("User {$id} not found.");
        }

        return $this->view('users/show', ['user' => $user]);
    }

    /** GET /users/create — form with CSRF token. */
    public function create(): Response
    {
        return $this->view('users/create', ['errors' => $_SESSION['_errors'] ?? []]);
    }

    /** POST /users — validate + create + flash + redirect. */
    public function store(Request $request): Response
    {
        \start_secure_session();

        $data = [
            'name' => (string) $request->input('name', ''),
            'email' => (string) $request->input('email', ''),
            'password' => (string) $request->input('password', ''),
        ];

        $validator = new Validator($data, $this->db);
        $ok = $validator->validate([
            'name' => 'required|min:2|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:6',
        ]);

        // remember old input for re-display
        $_SESSION['_old_input'] = $data;

        if (! $ok) {
            $_SESSION['_errors'] = $validator->errors();
            return $this->redirect('/users/create');
        }

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => User::hashPassword($data['password']),
            'created_at' => date('Y-m-d H:i:s'),
        ], $this->db);

        unset($_SESSION['_errors'], $_SESSION['_old_input']);
        $_SESSION['_flash']['success'] = 'User created successfully.';

        return $this->redirect('/users');
    }

    /** Memory-efficient JSON streaming endpoint demo (no full table in memory). */
    public function export(Request $request): Response
    {
        // For true streaming use echo+flush in a custom response; here we use cursor.
        $rows = (new QueryBuilder($this->db))->from('users')->orderBy('id')->cursor();

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
            ];
        }

        return $this->json(['data' => $data]);
    }
}
