<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\AdminModel;
use Throwable;

class AdminController extends Controller
{
    public function index(): void
    {
        Session::start();

        if (!isset($_SESSION["user_id"])) {
            $this->redirect("admin-login.php");
        }

        if (!$this->isAdminSession()) {
            http_response_code(403);
            $this->view("admin/forbidden", [
                "pageTitle" => "Access Denied | IskoFinds Admin",
            ], false);
            return;
        }

        $model = new AdminModel();
        $stats = $model->getDashboardStats();
        $recent = $model->getRecentActivity();
        $usersBrief = $model->getAllUsersBrief();

        $this->view("admin/dashboard", [
            "pageTitle" => "Admin Control Panel | IskoFinds",
            "csrfToken" => Session::csrfToken(),
            "adminName" => (string) ($_SESSION["full_name"] ?? "Administrator"),
            "adminUsername" => (string) ($_SESSION["username"] ?? "admin"),
            "currentUserId" => (int) ($_SESSION["user_id"] ?? 0),
            "stats" => $stats,
            "recent" => $recent,
            "usersBrief" => $usersBrief,
            "categories" => AdminModel::VALID_CATEGORIES,
            "conditions" => AdminModel::VALID_CONDITIONS,
            "transactionTypes" => AdminModel::VALID_TRANSACTION_TYPES,
            "transactionStatuses" => AdminModel::VALID_TRANSACTION_STATUSES,
        ], false);
    }

    public function login(): void
    {
        Session::start();

        if (isset($_SESSION["user_id"]) && $this->isAdminSession()) {
            $this->redirect("admin.php");
        }

        $status = (string) ($_GET["status"] ?? "");
        $message = "";
        $messageType = "";

        if (isset($_GET["logout"])) {
            $message = "You have been securely signed out of the Admin Control Panel.";
            $messageType = "success";
        } elseif ($status === "empty") {
            $message = "Please enter your administrator email/username and password.";
            $messageType = "danger";
        } elseif ($status === "invalid") {
            $message = "Invalid credentials. Please check your email/username and password.";
            $messageType = "danger";
        } elseif ($status === "forbidden") {
            $message = "This account does not have administrator privileges.";
            $messageType = "danger";
        } elseif ($status === "csrf") {
            $message = "Your session expired. Please try signing in again.";
            $messageType = "warning";
        } elseif ($status === "failed") {
            $message = "Unable to complete sign-in right now. Please try again.";
            $messageType = "danger";
        }

        $this->view("admin/login", [
            "pageTitle" => "Admin Login | IskoFinds",
            "csrfToken" => Session::csrfToken(),
            "message" => $message,
            "messageType" => $messageType,
            "isSignedInNonAdmin" => isset($_SESSION["user_id"]) && !$this->isAdminSession(),
            "currentUserName" => (string) ($_SESSION["full_name"] ?? ""),
        ], false);
    }

    public function authenticate(): void
    {
        if (!$this->isPost()) {
            $this->redirect("admin-login.php");
        }

        if (!Session::isValidCsrf($_POST["csrf_token"] ?? null)) {
            $this->redirect("admin-login.php?status=csrf");
        }

        $identifier = trim((string) ($_POST["identifier"] ?? ""));
        $password = (string) ($_POST["password"] ?? "");

        if ($identifier === "" || $password === "") {
            $this->redirect("admin-login.php?status=empty");
        }

        $model = new AdminModel();
        $result = $model->authenticateAdmin($identifier, $password);

        if (empty($result["ok"])) {
            $reason = $result["reason"] ?? "invalid";
            $this->redirect("admin-login.php?status=" . $reason);
        }

        $user = $result["user"];
        session_regenerate_id(true);
        $_SESSION["user_id"] = (int) $user["user_id"];
        $_SESSION["full_name"] = (string) $user["full_name"];
        $_SESSION["username"] = (string) $user["username"];
        $_SESSION["is_admin"] = true;
        $_SESSION["_admin_cache_uid"] = (int) $user["user_id"];
        $_SESSION["_admin_cache_val"] = true;
        $_SESSION["_admin_cache_at"] = time();

        $this->redirect("admin.php");
    }

    public function logout(): void
    {
        Session::start();
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                "",
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();
        $this->redirect("admin-login.php?logout=1");
    }

    private function isAdminSession(): bool
    {
        if (!empty($_SESSION["is_admin"])) {
            return true;
        }
        try {
            return Session::isAdmin();
        } catch (Throwable $e) {
            return false;
        }
    }
}
