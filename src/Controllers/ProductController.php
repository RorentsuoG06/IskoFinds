<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;

class ProductController extends Controller
{
    public function index(): void
    {
        $this->view("pages/listings", [
            "pageTitle" => "Listings | IskoFinds",
            "currentPage" => "listings",
        ]);
    }

    public function redirectLegacyProducts(): void
    {
        $query = trim((string) ($_SERVER["QUERY_STRING"] ?? ""));
        $target = $query !== "" ? "listings.php?" . $query : "listings.php";
        $this->redirect($target);
    }

    public function myListings(): void
    {
        Session::requireAuth("login.php");

        $this->view("pages/my_listings", [
            "pageTitle" => "My Listings | IskoFinds",
            "currentPage" => "my_listings",
            "csrfToken" => Session::csrfToken(),
        ]);
    }
}
