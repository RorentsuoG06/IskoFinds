<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;

class ForumController extends Controller
{
    public function index(): void
    {
        $isAuthenticated = Session::isAuthenticated();
        $this->view("pages/forum", [
            "pageTitle" => "Looking For Forum | IskoFinds",
            "currentPage" => "forum",
            "isAuthenticated" => $isAuthenticated,
            "csrfToken" => $isAuthenticated ? Session::csrfToken() : "",
            "currentUserId" => Session::userId() ?? 0,
        ]);
    }
}
