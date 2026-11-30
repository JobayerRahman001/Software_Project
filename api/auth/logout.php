<?php
// logout.php: Ends the current user session and displays a signed-out confirmation page.
// Lives in: <project>/api/auth/logout.php

// Loads the authentication file, which handles session initialization and authentication-related setup.
require_once '../../includes/auth.php';

// Retrieves the logged-in user's name from the session.
// The null coalescing operator (??) returns an empty string if the name is not available.
$name = $_SESSION['user']['name'] ?? '';

// Clears all session variables so the user's login information is removed.
$_SESSION = [];

// Checks whether PHP sessions are configured to use cookies.
if (ini_get('session.use_cookies')) {

    // Retrieves the current session cookie settings.
    $p = session_get_cookie_params();

    // Expires the session cookie by setting its expiration time in the past.
    // This removes the session cookie from the browser.
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

// Completely destroys the current server-side session.
session_destroy();

// Sets the response content type to HTML and specifies UTF-8 character encoding.
header('Content-Type: text/html; charset=utf-8');

// Defines a function that safely converts a value into an HTML-safe string.
// htmlspecialchars() prevents HTML characters from being interpreted as executable markup.
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">

<!-- Makes the page responsive on mobile phones, tablets, and desktop screens. -->
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Sets the browser tab title. -->
<title>Signed out | Hospital Management</title>

<!-- Automatically redirects the user to the login page after 8 seconds. -->
<meta http-equiv="refresh" content="8;url=login.php">

<!-- Establishes early connections to Google Fonts servers to improve font loading speed. -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Imports the Sora font with different font weights. -->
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