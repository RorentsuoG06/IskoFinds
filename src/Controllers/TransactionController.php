<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;

class TransactionController extends Controller
{
    public function index(): void
    {
        Session::requireAuth("login.php");

        $this->view("pages/transactions", [
            "pageTitle" => "Transactions | PUPMarket",
            "currentPage" => "transactions",
            "csrfToken" => Session::csrfToken(),
        ]);
    }
}
