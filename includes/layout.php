<?php
// Shared page frame: sidebar + top bar. Every dashboard page calls page_start() and page_end.
// require_once prevents auth.php from being included more than once.
require_once __DIR__ . '/auth.php';

// [file, label, icon, roles that can see it]
// MENU stores the navigation menu information for MediLink.
// Each array contains:
// 1. Page filename
// 2. Menu label displayed to the user
// 3. Font Awesome icon class
// 4. User roles permitted to see the menu item
const MENU = [
    ['patient-management.php',      'Patients',               'fa-user-injured',        ['admin', 'doctor', 'staff']],
    ['doctor-management.php',       'Doctors & Appointments', 'fa-user-md',             ['admin', 'doctor', 'staff']],
    ['prescription-management.php', 'Prescriptions & Tests',  'fa-prescription',        ['admin', 'doctor']],
    ['billing-insurance.php',       'Billing & Insurance',    'fa-file-invoice-dollar', ['admin', 'staff', 'financial', 'insurance']],
    ['ai-prediction.php',           'AI Prediction',          'fa-brain',               ['admin', 'doctor', 'datascientist', 'patient']],
    ['smart-recommendations.php',   'Smart Recommendations',  'fa-lightbulb',           ['admin', 'doctor', 'datascientist', 'patient']],
];

// page_start() creates the beginning section of a dashboard page.
// $title is the page title displayed in the browser tab and top bar.
// $roles contains the roles allowed to access this page.
// : array means this function returns an array.
function page_start(string $title, array $roles = []): array {

    // Checks whether the user is logged in and has permission to access this page.
    // If access is denied, require_page_login() redirects the user.
    // The authenticated user's information is stored in $user.
    $user = require_page_login($roles);

    // basename() extracts only the filename from the current script path.
    // This is used to identify which sidebar menu item is currently active.
    $current = basename($_SERVER['SCRIPT_NAME']);

    // Builds the navigation links for the current user.
    // array_merge() combines the dashboard link with the permitted MENU items.
    // The first array creates the dashboard menu item using the user's HOME entry.
    // array_filter() removes menu items that the user's role is not permitted to see.
    // fn($m) => ... is a PHP arrow function that checks the permitted roles.
    // $m[3] contains the allowed roles for each menu item.
    $links = array_merge([[HOME[$user['role']], 'Dashboard', 'fa-home', []]], array_filter(MENU, fn($m) => in_array($user['role'], $m[3])));
    ?>

<!DOCTYPE html>
<html lang="en">
<head>
  <!-- Defines the character encoding for the page. -->
  <meta charset="UTF-8">

  <!-- Makes the dashboard responsive on different screen sizes. -->
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Displays the dynamic page title followed by MediLink in the browser tab. -->
  <title><?= htmlspecialchars($title) ?> - MediLink</title>

  <!-- Loads the Inter font from Google Fonts. -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Loads Font Awesome icons used throughout the dashboard. -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <!-- Loads the shared CSS stylesheet for MediLink. -->
  <link rel="stylesheet" href="../css/style.css">

  <!-- Loads Chart.js for displaying charts and graphs. -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>

  <!-- Passes the logged-in user's role and information from PHP to JavaScript.
       ROLE contains the user's role.
       ME contains the complete user information stored in $user.
       json_encode() converts PHP values into JavaScript-compatible JSON. -->
  <script>const ROLE = <?= json_encode($user['role']) ?>, ME = <?= json_encode($user) ?>;</script>

  <!-- Loads the shared JavaScript functionality for MediLink. -->
  <script src="../js/app.js"></script>
</head>
<body>

  <!-- Sidebar navigation containing the MediLink logo and menu links. -->
  <nav class="sidebar" id="sidebar">

    <!-- Displays the MediLink brand name and heartbeat icon. -->
    <div class="brand"><i class="fas fa-heartbeat"></i> MediLink</div>

    <!-- Loops through the navigation links available to the current user.
         Each link contains a filename, label, and icon.
         The fourth array value (roles) is not needed inside this loop. -->
    <?php foreach ($links as [$file, $label, $icon]): ?>

      <!-- Creates a sidebar link.
           href specifies the destination page.
           The active class is added when the link matches the current page.
           The icon and label are displayed inside the link. -->
      <a href="<?= $file ?>" class="<?= $file === $current ? 'active' : '' ?>"><i class="fas <?= $icon ?>"></i> <?= $label ?></a>

    <?php endforeach; ?>

    <!-- Pushes the logout link towards the bottom of the sidebar.
         Its visual behavior is controlled by CSS. -->
    <div class="spacer"></div>

    <!-- Provides a link to the logout PHP endpoint. -->
    <a href="../api/auth/logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </nav>

  <!-- Main dashboard container. -->
  <div class="main">

    <!-- Top navigation bar containing the page title and user information. -->
    <header class="topbar">

      <!-- Left side of the top bar: sidebar toggle button and page title. -->
      <div style="display:flex;align-items:center;gap:.75rem">

        <!-- Clicking this button toggles the open class on the sidebar.
             This is used for opening and closing the sidebar on smaller screens. -->
        <button class="btn menu-btn" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>

        <!-- Displays the current page title.
             htmlspecialchars() prevents HTML special characters in the title
             from being interpreted as HTML. -->
        <h1><?= htmlspecialchars($title) ?></h1>
      </div>

      <!-- Right side of the top bar. -->
      <div class="right">

        <!-- Calls the JavaScript toggleTheme() function to switch
             between dark mode and light mode. -->
        <button class="btn" onclick="toggleTheme()" title="Dark / light mode"><i class="fas fa-circle-half-stroke"></i></button>

        <!-- Displays the logged-in user's name, initial, and role. -->
        <div class="user-chip">

          <!-- Displays the first character of the user's name in uppercase.
               htmlspecialchars() safely outputs the character. -->
          <div class="avatar"><?= htmlspecialchars(strtoupper($user['name'][0])) ?></div>

          <!-- Displays the full name and capitalized user role. -->
          <div><?= htmlspecialchars($user['name']) ?><small><?= ucfirst($user['role']) ?></small></div>
        </div>
      </div>
    </header>

    <!-- Main content area.
         Individual dashboard pages place their own content inside this section. -->
    <main class="content">

<?php
    // Returns the authenticated user's information to the dashboard page.
    return $user;
}

// page_end() closes the HTML structure opened by page_start().
// : void means this function does not return a value.
function page_end(): void { ?>

    <!-- Closes the main content area. -->
    </main>

  <!-- Closes the main dashboard container. -->
  </div>

  <!-- Empty container used by JavaScript to display toast notifications. -->
  <div id="toast"></div>

</body>
</html>

<?php }