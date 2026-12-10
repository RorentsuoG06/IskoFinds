<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;

class ChatController extends Controller
{
    public function index(): void
    {
        Session::requireAuth("login.php");

        $productId = filter_input(INPUT_GET, "product", FILTER_VALIDATE_INT);
        if ($productId === false || $productId < 1) {
            $productId = null;
        }

        $transactionId = filter_input(INPUT_GET, "transaction", FILTER_VALIDATE_INT);
        if ($transactionId === false || $transactionId < 1) {
            $transactionId = null;
        }

        $peerUserId = filter_input(INPUT_GET, "user", FILTER_VALIDATE_INT);
        if ($peerUserId === false || $peerUserId < 1) {
            $peerUserId = null;
        }

        $this->view("pages/chats", [
            "pageTitle" => "Chats | IskoFinds",
            "currentPage" => "chats",
            "csrfToken" => Session::csrfToken(),
            "productId" => $productId,
            "transactionId" => $transactionId,
            "peerUserId" => $peerUserId,
        ]);
    }
}
