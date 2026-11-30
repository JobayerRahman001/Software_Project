
<?php
// Session + small helper functions used by every API file and page.
// File location: <project>/includes/auth.php

// Loads the database configuration file.
// __DIR__ represents the directory where this auth.php file is located.
// require_once prevents the same database file from being included multiple times.
require_once __DIR__ . '/../config/database.php';

// ---- Settings -------------------------------------------------------

// Defines the login page path relative to the project root.
const LOGIN_PAGE   = 'api/auth/login.php';

// Defines the maximum allowed idle time in seconds.
// 1800 seconds = 30 minutes.
// If set to 0, the idle timeout feature is disabled.
const IDLE_SECONDS = 1800;

// ---- Session --------------------------------------------------------

// Checks whether a PHP session has already been started.
// This prevents PHP from starting the same session more than once.
if (session_status() === PHP_SESSION_NONE) {

    // Enables strict session mode.
    // PHP accepts only valid session IDs created by the server.
    ini_set('session.use_strict_mode', '1');

    // Configures the session cookie security and behavior.
    session_set_cookie_params([
        'lifetime' => 0,                         // Cookie expires when the browser session ends.
        'path'     => '/',                       // Cookie is available throughout the project.
        'secure'   => !empty($_SERVER['HTTPS']), // Sends the cookie over HTTPS when HTTPS is active.
        'httponly' => true,                      // Prevents JavaScript from reading the session cookie.
        'samesite' => 'Lax',                     // Provides protection against many cross-site request scenarios.
    ]);

    // Starts the PHP session.
    // PHP can now access and store information in the $_SESSION array.
    session_start();
}

// Idle timeout: automatically removes the login if the user has been inactive too long.

// Checks whether the idle timeout is enabled and a user is currently logged in.
if (IDLE_SECONDS > 0 && isset($_SESSION['user'])) {

    // Calculates the time elapsed since the user's last recorded activity.
    // If the elapsed time is greater than 1800 seconds, the login information is removed.
    if (time() - ($_SESSION['last_seen'] ?? time()) > IDLE_SECONDS) {
        unset($_SESSION['user']);
    }
}

// Updates the last activity timestamp to the current server time.
// This value is used to calculate the next idle timeout.
$_SESSION['last_seen'] = time();

// Which dashboard each role lands on after login.

// Defines the dashboard page associated with each user role.
// This mapping helps the application redirect users to their appropriate dashboard.
const HOME = [
    'admin' => 'admin-dashboard.php',         'doctor'        => 'doctor-dashboard.php',
    'patient' => 'patient-dashboard.php',     'staff'         => 'staff-dashboard.php',
    'financial' => 'financial-dashboard.php', 'datascientist' => 'datascientist-dashboard.php',
    'insurance' => 'insurance-dashboard.php',
];

// ---- Helpers --------------------------------------------------------

// Creates the correct URL path to a project file.
// It works even when the PHP file calling this function is inside a different folder.
// Example: app_url('dashboards/admin-dashboard.php')
// Result: /hospital/dashboards/admin-dashboard.php
function app_url(string $path = ''): string {

    // static means the variable retains its value between function calls.
    // Initially, the base project URL is unknown.
    static $base = null;

    // Calculates the project URL only once.
    if ($base === null) {

        // Gets the server's document root directory.
        // Replaces Windows backslashes with forward slashes.
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');

        // Gets the actual project root directory.
        // __DIR__ points to includes/, so /.. moves one directory up.
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

        // Checks whether the project directory is inside the server document root.
        // If it is, extracts the project's relative URL path.
        // Otherwise, uses an empty base path.
        $base = ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) ? rtrim(substr($appRoot, strlen($docRoot)), '/') : '';
    }

    // Combines the base project URL with the requested file path.
    // ltrim() removes unnecessary leading slashes from the supplied path.
    return $base . '/' . ltrim($path, '/');
}

// Checks whether a person is opening a page directly in a browser,
// rather than making an API request using fetch() or another HTTP client.
function wants_html(): bool {

    // Returns true only when:
    // 1. The HTTP request method is GET.
    // 2. No format parameter is provided in the URL.
    // 3. The browser's Accept header includes text/html.
    return $_SERVER['REQUEST_METHOD'] === 'GET'
        && !isset($_GET['format'])
        && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html');
}

// Sends a JSON response to the client and stops PHP execution.
// $data contains the response information.
// $code represents the HTTP status code (default is 200).
function json_out(array $data, int $code = 200): void {

    // Sets the HTTP response status code.
    // Examples: 200 = OK, 201 = Created, 400 = Bad Request.
    http_response_code($code);

    // Tells the browser or API client that the response contains JSON.
    header('Content-Type: application/json; charset=UTF-8');

    // Prevents the browser from storing the API response in its cache.
    header('Cache-Control: no-store');

    // Converts the PHP array into JSON format and sends it to the client.
    echo json_encode($data);

    // Stops execution so no additional output is added to the JSON response.
    exit;
}

// Reads the JSON data sent by the client in an HTTP request body.
// Returns the decoded information as a PHP array.
function body(): array {

    // Reads the raw request body using php://input.
    // json_decode() converts the JSON text into a PHP array.
    // The second argument, true, requests an associative array.
    $data = json_decode(file_get_contents('php://input'), true);

    // Checks whether the decoded result is an array.
    // If valid, returns the data; otherwise, returns an empty array.
    return is_array($data) ? $data : [];
}

// For API files: stops the request with HTTP 401 if the user is not logged in
// or HTTP 403 if the logged-in user does not have the required role.
function require_api_login(array $roles = []): array {

    // Retrieves the logged-in user's information from the session.
    // If no user information exists, $u becomes null.
    $u = $_SESSION['user'] ?? null;

    // Checks whether the user is logged in.
    // If not, sends a JSON error response with HTTP 401 (Unauthorized).
    if (!$u) json_out(['status' => 'error', 'message' => 'Please log in'], 401);

    // Checks whether a role restriction was provided.
    // in_array() checks whether the current user's role is included in the allowed roles.
    // If the role is not allowed, returns HTTP 403 (Forbidden).
    if ($roles && !in_array($u['role'], $roles)) json_out(['status' => 'error', 'message' => 'Not allowed'], 403);

    // Returns the authenticated user's information to the calling API file.
    return $u;
}

// For normal PHP pages: redirects users to the login page if they are not logged in
// or redirects them to their own dashboard if they have the wrong role.
function require_page_login(array $roles = []): array {

    // Prevents browsers from caching protected pages.
    // This helps prevent the Back button from displaying a protected page after sign-out.
    header('Cache-Control: no-store');

    // Retrieves the current logged-in user's information from the session.
    $u = $_SESSION['user'] ?? null;

    // If the user is not logged in, redirects them to the login page.
    // exit stops execution after the redirect header is sent.
    if (!$u) { header('Location: ' . app_url(LOGIN_PAGE)); exit; }

    // Checks whether the current user's role is permitted to access this page.
    if ($roles && !in_array($u['role'], $roles)) {

        // If the role is not allowed, redirects the user to their own dashboard.
        // HOME maps each role to its corresponding dashboard filename.
        // The null coalescing operator provides an empty string if no dashboard is found.
        header('Location: ' . app_url('dashboards/' . (HOME[$u['role']] ?? '')));

        // Stops execution so the restricted page cannot continue loading.
        exit;
    }

    // Returns the authenticated user's information when access is permitted.
    return $u;
}
