<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Controller;
use Core\Request;
use Core\Response;

/**
 * WHY: Demonstrates view rendering + DI. Renders the welcome page.
 */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('home/index', [
            'title' => 'MiniMVC',
            'name' => $request->query('name', 'friend'),
        ]);
    }
}
