<?php
// Shared page layout for all MediLink dashboard pages.
// This file provides the common structure that appears on every dashboard:
// a sidebar for navigation, a top navigation bar, and the main content area.
// Each dashboard page calls page_start() to open this layout
// and page_end() to close it.

// require_once includes auth.php only once, even if another included file
// has already loaded it. This prevents duplicate declarations and ensures
// that session handling, database connection settings, and authentication
// helper functions are available in this file.
require_once __DIR__ . '/auth.php';

// [file, label, icon, roles that can see it]
// MENU is a constant array that defines the navigation items available in MediLink.
// Each inner array represents one menu item and contains four pieces of information:
//
// 1. file  – The PHP filename that opens when the menu item is clicked.
// 2. label – The text displayed beside the icon in the sidebar.
// 3. icon  – The Font Awesome CSS class used to display the menu icon.
// 4. roles – An array of user roles allowed to see and use that menu item.
//
// This role-based menu structure ensures that users only see navigation options
// relevant to their responsibilities. For example, patients cannot see
// administrative patient-management options.
const MENU = [
    ['patient-management.php',      'Patients',               'fa-user-injured',        ['admin', 'doctor', 'staff']],
    ['doctor-management.php',       'Doctors & Appointments', 'fa-user-md',             ['admin', 'doctor', 'staff']],
    ['prescription-management.php', 'Prescriptions & Tests',  'fa-prescription',        ['admin', 'doctor']],
    ['billing-insurance.php',       'Billing & Insurance',    'fa-file-invoice-dollar', ['admin', 'staff', 'financial', 'insurance']],
    ['ai-prediction.php',           'AI Prediction',          'fa-brain',               ['admin', 'doctor', 'datascientist', 'patient']],
    ['smart-recommendations.php',   'Smart Recommendations',  'fa-lightbulb',           ['admin', 'doctor', 'datascientist', 'patient']],
];

// page_start() is responsible for generating the common beginning structure
// of every MediLink dashboard page.
//
// $title receives the name of the current page. It is used in the browser tab
// and displayed as the heading in the dashboard's top navigation bar.
//
// $roles is an optional array containing the user roles permitted to access
// the current page. It is passed to the authentication function for permission checking.
//
// The return type ": array" indicates that this function returns an array,
// specifically the authenticated user's information.
function page_start(string $title, array $roles = []): array {

    // Calls require_page_login() from auth.php to verify the current user's access.
    // First, it checks whether a user is logged in.
    // Then, if $roles is not empty, it checks whether the user's role
    // is included in the list of roles allowed to access this page.
    //
    // If the user is not logged in, the function redirects them to the login page.
    // If the user is logged in but has an unauthorized role, it redirects them
    // to their appropriate dashboard.
    //
    // If access is permitted, the authenticated user's information is returned
    // and stored in the $user variable for use throughout this layout.
    $user = require_page_login($roles);

    // $_SERVER['SCRIPT_NAME'] contains the path of the PHP file currently running.
    // basename() extracts only the filename from that path.
    //
    // For example:
    // If the current path is "/MediLink/dashboards/patient-management.php",
    // basename() returns "patient-management.php".
    //
    // The filename is stored in $current so the sidebar can identify
    // which navigation item belongs to the currently opened page.
    $current = basename($_SERVER['SCRIPT_NAME']);

    // Creates the navigation links that will appear in the dashboard sidebar.
    //
    // array_merge() combines two arrays into one:
    //
    // First array:
    // Creates the Dashboard menu item using the dashboard filename
    // associated with the currently logged-in user's role.
    //
    // HOME[$user['role']] retrieves the correct dashboard filename
    // from the HOME constant defined in auth.php.
    //
    // Second array:
    // array_filter() checks every item inside the MENU array.
    // It keeps only the menu items whose permitted-role list includes
    // the currently logged-in user's role.
    //
    // fn($m) => ... is a PHP arrow function.
    // Here, $m represents one individual menu item from the MENU array.
    //
    // $m[3] accesses the fourth element of that menu item,
    // which contains the array of roles allowed to see it.
    //
    // in_array() checks whether the current user's role exists
    // inside that permitted-role array.
    //
    // Finally, array_merge() combines the Dashboard link and the filtered
    // menu items into one array stored in $links.
    $links = array_merge([[HOME[$user['role']], 'Dashboard', 'fa-home', []]], array_filter(MENU, fn($m) => in_array($user['role'], $m[3])));
    ?>

<!DOCTYPE html>
<html lang="en">
<head>
  <!-- Declares UTF-8 character encoding.
       It allows the browser to correctly display letters, numbers,
       symbols, and special characters used throughout the page. -->
  <meta charset="UTF-8">

  <!-- Configures the page viewport for responsive design.
       width=device-width makes the page width match the device screen.
       initial-scale=1 sets the initial zoom level to 100%.
       Together, these settings help the dashboard display properly
       on desktops, tablets, and mobile devices. -->
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Sets the browser tab title dynamically.
       htmlspecialchars() converts special HTML characters in $title
       into safe HTML entities before displaying the value.
       This helps prevent unwanted HTML or script injection.
       " - MediLink" is added after the page title to identify the application. -->
  <title><?= htmlspecialchars($title) ?> - MediLink</title>

  <!-- Imports the Inter font family from Google Fonts.
       The URL requests font weights 400, 500, 600, and 700.
       These represent regular, medium, semibold, and bold text.
       The imported font can then be used by the shared CSS stylesheet. -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Loads Font Awesome version 6.5.1.
       This external stylesheet provides icon classes such as
       fa-user-injured, fa-home, and fa-brain.
       These icons are used in the sidebar, buttons, and other dashboard elements. -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <!-- Connects the dashboard to the shared MediLink CSS file.
       The stylesheet controls the visual appearance of the dashboard,
       including colors, fonts, spacing, sidebar, top bar, cards,
       tables, buttons, forms, and responsive layouts.
       The relative path ../css/style.css points to the CSS folder
       one directory level above the current dashboard folder. -->
  <link rel="stylesheet" href="../css/style.css">

  <!-- Loads Chart.js version 4, a JavaScript library for creating charts.
       Dashboard pages can use this library to display information
       through visual representations such as bar charts, line charts,
       and other statistical graphs. -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>

  <!-- Transfers information from PHP into JavaScript.
       PHP executes on the server, while JavaScript executes in the browser.
       json_encode() converts the PHP values into valid JSON so that
       JavaScript can safely receive and use them.

       ROLE:
       Stores the role of the currently logged-in user.
       Example: "admin", "doctor", "patient", or "staff".

       ME:
       Stores the authenticated user's information from the $user array,
       such as the user's ID, name, email, and role, depending on
       the information available in the session.

       These JavaScript constants allow the shared app.js file and
       dashboard scripts to access the logged-in user's information
       without needing to retrieve it again immediately. -->
  <script>const ROLE = <?= json_encode($user['role']) ?>, ME = <?= json_encode($user) ?>;</script>

  <!-- Loads the shared JavaScript file used by MediLink.
       This file contains common interactive functionality that can be
       reused across dashboard pages, rather than writing the same
       JavaScript code separately on every page.
       The relative path ../js/app.js points to the shared JavaScript folder. -->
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