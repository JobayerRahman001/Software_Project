<?php
// ================================================================
// MediLink - LOGOUT PAGE
// ================================================================
//
// This file is responsible for logging out the currently authenticated user.
//
// Its main responsibilities are:
// 1. Retrieve the current user's name before clearing the session.
// 2. Remove the user's session information.
// 3. Delete the session cookie from the browser.
// 4. Destroy the server-side session.
// 5. Display a logout confirmation page.
// 6. Automatically redirect the user to the login page after 8 seconds.
//
// File location: <project>/api/auth/logout.php

// Loads the shared authentication file.
//
// auth.php initializes the PHP session and provides common authentication
// functions and database configuration used throughout MediLink.
//
// It must be included before accessing $_SESSION so that the session
// is available to this logout script.
//
// The relative path '../../includes/auth.php' moves two directory levels
// upward from the current api/auth folder and enters the includes folder.
//
// require_once ensures that the file is included only once.
require_once '../../includes/auth.php';

// Retrieves the name of the currently logged-in user from the session.
//
// $_SESSION is a PHP superglobal associative array that stores
// session information across multiple HTTP requests.
//
// $_SESSION['user'] contains the authenticated user's information.
// ['name'] accesses the name field inside that user information.
//
// The ?? (null coalescing) operator checks whether the requested value
// exists and is not null.
//
// If the user's name is unavailable, an empty string ('') is assigned.
//
// IMPORTANT:
// This line must execute before clearing $_SESSION because the user's
// information will no longer be available after the session is cleared.
//
// The name can still be displayed on the logout confirmation page
// because it has been saved separately in the $name variable.
$name = $_SESSION['user']['name'] ?? '';

// Clears all variables stored in the current PHP session.
//
// $_SESSION is a superglobal array containing session data such as:
// - Logged-in user's ID
// - User's name
// - Email address
// - Assigned role
// - Other session-related information
//
// Assigning an empty array removes all these stored session values.
//
// This means the application no longer has the user's login information
// available in the current session.
//
// Notice that $name is a separate PHP variable, so its value is preserved.
$_SESSION = [];

// Checks whether PHP is configured to store session IDs in browser cookies.
//
// ini_get() retrieves the current value of a PHP configuration setting.
//
// 'session.use_cookies' controls whether PHP uses cookies to store
// the session identifier in the user's browser.
//
// If cookies are enabled, the condition executes the following block
// to remove the existing session cookie from the browser.
if (ini_get('session.use_cookies')) {

    // Retrieves the configuration settings of the current session cookie.
    //
    // session_get_cookie_params() returns an associative array containing
    // cookie settings such as:
    //
    // lifetime  - How long the cookie should remain valid.
    // path      - The URL path where the cookie is available.
    // domain    - The domain associated with the cookie.
    // secure    - Whether the cookie is restricted to HTTPS.
    // httponly  - Whether JavaScript can access the cookie.
    //
    // These settings are stored in $p so that the cookie can be expired
    // using the same path, domain, and security configuration.
    $p = session_get_cookie_params();

    // Removes the PHP session cookie from the user's browser.
    //
    // session_name() retrieves the name of the current session cookie.
    // In a typical PHP configuration, this name is PHPSESSID.
    //
    // The second argument ('') sets the cookie value to an empty string.
    //
    // time() returns the current Unix timestamp.
    // Subtracting 42000 seconds sets the expiration time in the past.
    // Because the expiration time is already past, the browser treats
    // the existing session cookie as expired and removes it.
    //
    // The remaining arguments reuse the original cookie settings:
    //
    // $p['path']     - Keeps the same cookie path.
    // $p['domain']   - Keeps the same cookie domain.
    // $p['secure']   - Preserves the HTTPS security setting.
    // $p['httponly'] - Preserves the JavaScript access restriction.
    //
    // This is important because the browser must receive the cookie
    // deletion instruction with matching cookie scope settings.
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

// Completely destroys the current server-side PHP session.
//
// session_destroy() removes the data associated with the current session
// from the server-side session storage.
//
// This completes the server-side part of the logout process.
//
// Note that clearing $_SESSION and destroying the session are separate
// operations: the first clears the session variables in the current script,
// while this function destroys the stored session data.
session_destroy();

// Defines the response content type as HTML.
//
// header() sends an HTTP response header to the browser.
//
// 'text/html' tells the browser that the response contains HTML content.
//
// 'charset=utf-8' specifies the character encoding so that text,
// symbols, and special characters are displayed correctly.
//
// This header is sent before the HTML document begins.
header('Content-Type: text/html; charset=utf-8');

// Creates a PHP arrow function named $e for safely escaping output.
//
// The function accepts one value, represented by $s.
//
// (string)$s converts the supplied value into a string.
//
// htmlspecialchars() converts special HTML characters into HTML entities.
// For example:
// < becomes &lt;
// > becomes &gt;
// " becomes &quot;
// ' becomes &#039;
//
// ENT_QUOTES tells PHP to escape both single and double quotation marks.
//
// 'UTF-8' specifies the character encoding used for the conversion.
//
// This helps prevent user-controlled text from being interpreted
// as HTML markup or executable script when inserted into a webpage.
//
// The function can be reused whenever dynamic PHP data needs
// to be displayed safely inside the HTML page.
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>

<!-- ================================================================
     HTML - LOGOUT CONFIRMATION PAGE
================================================================ -->

<!DOCTYPE html>
<!-- Declares that the document uses the HTML5 standard. -->

<html lang="en">
<!-- Root HTML element.
     lang="en" identifies English as the primary language of the page. -->

<head>
<!-- Contains page metadata, browser settings, title, and external resources. -->

<meta charset="utf-8">
<!-- Sets the character encoding to UTF-8.
     This allows the browser to display text and special characters correctly. -->

<!-- Configures the viewport for responsive webpage behavior.
     width=device-width makes the page match the device's screen width.
     initial-scale=1 sets the initial zoom level to 100%.
     This helps the logout page display correctly on mobile phones,
     tablets, and desktop computers. -->
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Sets the title displayed in the browser tab.
     "Signed out" indicates that the logout operation has completed.
     "Hospital Management" identifies the application. -->
<title>Signed out | Hospital Management</title>

<!-- Configures automatic redirection using HTML metadata.
     http-equiv="refresh" instructs the browser to refresh or navigate
     after a specified number of seconds.

     content="8;url=login.php" means:
     8       - Wait for 8 seconds.
     url=login.php - Then navigate to the login.php page.

     This gives the user time to see the logout confirmation
     before returning to the login page. -->
<meta http-equiv="refresh" content="8;url=login.php">

<!-- Establishes an early connection to the Google Fonts server.
     This allows the browser to prepare the connection before
     downloading the actual font stylesheet, potentially improving
     font-loading performance. -->
<link rel="preconnect" href="https://fonts.googleapis.com">

<!-- Establishes an early connection to Google's font file server.
     crossorigin enables the appropriate cross-origin connection behavior
     when the browser requests the font files. -->
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Imports the Sora font family from Google Fonts.
     The URL requests the following font weights:

     400 = Regular
     500 = Medium
     600 = Semi-bold

     rel="stylesheet" tells the browser to load this resource as CSS.
     The imported font can then be used in the page's CSS to control
     the appearance of headings, messages, and other text. -->
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  /* Defines reusable color and font variables for the entire page. */
  :root { --ice:#EAF3F6; --ink:#0B2A3C; --soft:#A9C4D0; --signal:#00A3A1; --deep:#007B7A; --font:"Sora","Segoe UI",system-ui,sans-serif; }

  /* Applies a consistent box model and removes default margins from all elements. */
  * { box-sizing:border-box; margin:0; }

  /* Styles the main page background and centers the logout card vertically and horizontally. */
  body { min-height:100vh; display:grid; place-items:center; padding:24px; font-family:var(--font); color:#fff; background:var(--ink); -webkit-font-smoothing:antialiased;
         /* Creates a subtle grid pattern over the dark background. */
         background-image:linear-gradient(rgba(191,233,234,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(191,233,234,.07) 1px,transparent 1px); background-size:32px 32px; }

  /* Controls the width and alignment of the logout confirmation content. */
  .card { width:100%; max-width:460px; text-align:center; }

  /* Creates the small square medical-style icon container above the message. */
  .mark { width:44px; height:44px; border-radius:10px; background:var(--signal); display:grid; place-items:center; margin:0 auto 28px; }

  /* Controls the size of the SVG icon inside the mark container. */
  .mark svg { width:26px; height:26px; }

  /* Styles the decorative ECG waveform displayed on the logout page. */
  svg.line { width:100%; height:80px; display:block; margin:0 auto 24px; }

  /* Sets the ECG waveform to have no fill and gives it a teal stroke. */
  svg.line path { fill:none; stroke:var(--signal); stroke-width:2.5; stroke-linecap:round; stroke-linejoin:round; }

  /* Styles the main signed-out heading. */
  h1 { font-size:1.9rem; font-weight:500; letter-spacing:-.015em; }

  /* Styles the explanatory paragraphs below the heading. */
  p { color:var(--soft); margin-top:10px; }

  /* Styles the sign-in button, including spacing, background, text, and rounded corners. */
  .btn { display:inline-block; margin-top:28px; padding:15px 30px; border-radius:12px; background:var(--signal); color:#fff; font-weight:600; text-decoration:none; transition:background .15s; }

  /* Changes the sign-in button background when the mouse pointer hovers over it. */
  .btn:hover { background:var(--deep); }

  /* Adds a visible outline when the button receives keyboard focus. */
  .btn:focus-visible { outline:3px solid #fff; outline-offset:3px; }

  /* Styles the automatic redirect countdown text. */
  .count { margin-top:18px; font-size:.85rem; }

  /* Runs the ECG drawing animation only when the user has not requested reduced motion. */
  @media (prefers-reduced-motion:no-preference) {

    /* Creates the initial hidden state of the ECG line and applies the drawing animation. */
    svg.line path { stroke-dasharray:420; stroke-dashoffset:420; animation:draw 1.6s ease-out forwards; }

    /* Defines the animation that gradually reveals the ECG waveform. */
    @keyframes draw { to { stroke-dashoffset:0; } }
  }
</style>
</head>

<body>

<!-- Main container that holds all logout confirmation content. -->
<main class="card">

  <!-- Displays a decorative medical-style plus icon. aria-hidden prevents screen readers from reading it. -->
  <div class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0B2A3C" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></div>

  <!-- Displays a decorative ECG waveform using SVG path coordinates. -->
  <svg class="line" viewBox="0 0 400 80" aria-hidden="true" preserveAspectRatio="none"><path d="M0 44 H110 L124 44 L134 30 L146 44 H168 L178 50 L190 8 L202 66 L212 44 H252 L268 34 L284 44 H400"/></svg>

  <!-- Displays the main logout confirmation message. -->
  <h1>You're signed out</h1>

  <!-- Displays a personalized logout message.
       If the user's name exists, it appears before the message.
       Otherwise, the message starts with "Your".
       $e() safely escapes the user's name before displaying it. -->
  <p><?= $name ? $e($name) . ', your' : 'Your' ?> session has ended and nothing was left on this device. Thanks for using Hospital Management.</p>

  <!-- Provides a button that allows the user to return to the login page immediately. -->
  <a class="btn" href="login.php">Sign in again</a>

  <!-- Displays the countdown before the automatic redirect to the login page. -->
  <p class="count">Returning to sign-in in <span id="s">8</span> seconds</p>
</main>

<script>
  // Initializes the countdown variable with 8 seconds.
  let s = 8;

  // Selects the HTML span element where the remaining seconds will be displayed.
  const el = document.getElementById('s');

  // Runs this function every 1000 milliseconds (1 second).
  setInterval(() => {

    // Checks that the countdown has not reached zero.
    if (s > 0)

      // Decreases the countdown by one and updates the displayed number.
      el.textContent = --s;

  }, 1000);
</script>

</body>
</html>