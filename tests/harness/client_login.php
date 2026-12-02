<?php
/**
 * Test only - logs in a client (UserAuthenticator) for the HTTP level tests without the browser login
 * challenge. The password is still verified. Runs only through php-cgi started by the harness (SPARK_TESTS=1).
 *   client_login.php?email=...&password=...  → prints LOGGED_IN and sets the session cookies
 */
if (!str_starts_with(PHP_SAPI, "cgi") || getenv("SPARK_TESTS") !== "1") {
    exit;
}

include_once("auth/UserAuthenticator.php");

class TestUserAuthenticator extends UserAuthenticator
{
    public function verifyTokenHMAC(PasswordHash $hash, string $client_hmac) : void
    {
        //the browser challenge is not part of these tests
    }
}

Session::Start();
$auth = new TestUserAuthenticator();
$auth->login((string)($_GET["email"] ?? ""), (string)($_GET["password"] ?? ""), "");
echo "LOGGED_IN";
