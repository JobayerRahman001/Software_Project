<?php
/*
 * MediLink - Login Page
 *
 * This PHP file handles the login process and displays the login page.
 *
 * It has two main responsibilities:
 *
 * POST: Processes login requests.
 *       When the user submits the login form, JavaScript sends the
 *       login information to this PHP file using a POST request.
 *       PHP validates the information and checks the database.
 *
 * GET: Displays the sign-in page.
 *      When someone opens this page normally through a browser,
 *      PHP displays the login interface.
 */

// Loads the authentication configuration, session management,
// database connection setup, and shared authentication helper functions.
//
// __DIR__ is the directory containing the current PHP file.
// '../../includes/auth.php' moves two directory levels upward
// and then enters the includes folder to locate auth.php.
//
// require_once ensures that auth.php is included only once.
require_once '../../includes/auth.php';

// Stores the relative path to the project root directory.
//
// '../../' means moving two directory levels upward from the current file.
//
// This variable can be used later to construct paths to other project
// resources, such as dashboard pages, CSS files, or other PHP files.
$ROOT = '../../';

/* =========================================================
   1. LOGIN API - AUTHENTICATION FUNCTIONALITY
========================================================= */

// Checks the HTTP request method used to access this PHP file.
//
// $_SERVER['REQUEST_METHOD'] contains the method of the current request.
//
// POST is used when the login form submits information to the server.
// This condition ensures that the following authentication code
// executes only when the page receives a POST request.
//
// A normal browser request to display the login page generally uses GET.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Calls the body() helper function defined in auth.php.
    //
    // body() reads the raw request content using php://input
    // and attempts to decode it as JSON.
    //
    // The decoded JSON data is returned as a PHP associative array.
    //
    // For example, JavaScript might send:
    // {
    //     "email": "user@example.com",
    //     "role": "doctor",
    //     "password": "mypassword"
    // }
    //
    // The decoded information is stored in $in so that PHP
    // can access the submitted login fields.
    $in = body();

    // Extracts the email address from the submitted JSON data.
    //
    // $in['email'] accesses the email field.
    // The ?? operator provides an empty string if the field does not exist.
    // trim() removes unnecessary whitespace from the beginning and end
    // of the submitted email address.
    //
    // This helps prevent accidental spaces from affecting the email lookup.
    $email = trim($in['email'] ?? '');

    // Extracts the selected user role from the JSON request.
    //
    // The role identifies which type of MediLink account is attempting
    // to log in, such as admin, doctor, patient, or staff.
    //
    // If the role field is missing, the ?? operator assigns an empty string.
    $role = $in['role'] ?? '';

    // Extracts the password entered by the user.
    //
    // If the password field is missing, an empty string is assigned.
    // The extracted password will later be checked against
    // the password hash stored in the database.
    $password = $in['password'] ?? '';

    // Performs server-side validation of the submitted login information.
    //
    // The login request is rejected if any of the following conditions
    // is true:
    //
    // !$email:
    // Checks whether the email value is empty.
    //
    // !$password:
    // Checks whether the password value is empty.
    //
    // !isset(HOME[$role]):
    // HOME is the role-to-dashboard mapping constant defined in auth.php.
    // HOME[$role] checks whether the submitted role exists as a valid
    // key in that mapping.
    //
    // isset() returns true if the specified entry exists and is not null.
    // The ! operator reverses the result, so an invalid or missing role
    // causes the validation to fail.
    //
    // The || operator means OR.
    // Therefore, if even one of these conditions is true,
    // the login request is rejected.
    if (
        !$email ||
        !$password ||
        !isset(HOME[$role])
    ) {
        // Sends a JSON error response to the browser.
        //
        // json_out() is a helper function from auth.php.
        // It sets the HTTP response status, defines the response content
        // type as JSON, outputs the supplied data, and stops execution.
        //
        // 'status' communicates that the request failed.
        // 'message' explains which information is required.
        //
        // HTTP 400 means Bad Request.
        // It indicates that the client submitted incomplete or invalid
        // required information.
        //
        // Because json_out() calls exit, the remaining login code
        // will not execute after this error response.
        json_out([
            'status' => 'error',
            'message' => 'Email, password and role are required'
        ], 400);
    }

    // Prepares an SQL query to search for the submitted user's account
    // in the users table of the MediLink database.
    //
    // db() is a database helper function loaded through auth.php.
    // It provides the database connection, usually as a PDO object.
    //
    // prepare() creates a prepared SQL statement.
    // The question marks (?) are placeholders for values that will
    // be supplied separately when the statement is executed.
    //
    // SELECT user_id, email, role, password_hash:
    // Retrieves four specific columns from the matching user record:
    //
    // user_id:
    // The unique identifier of the user.
    //
    // email:
    // The user's registered email address.
    //
    // role:
    // The account's assigned role in MediLink.
    //
    // password_hash:
    // The securely hashed password stored in the database.
    //
    // FROM users:
    // Specifies that the information will be retrieved from the users table.
    //
    // WHERE email = ? AND role = ?:
    // Searches for an account whose email and role both match
    // the values submitted by the user.
    //
    // AND is important here because both conditions must be satisfied.
    //
    // AND is_active = 1:
    // Ensures that only active accounts are considered.
    // Accounts with is_active set to 0 are excluded from the result.
    //
    // Using placeholders in a prepared statement helps protect
    // the database query against SQL injection.
    //
    // At this stage, the query is prepared but has not yet been executed.
    // The submitted email and role will be supplied in a later statement.
    $stmt = db()->prepare(
        'SELECT user_id, email, role, password_hash
         FROM users
         WHERE email = ? AND role = ? AND is_active = 1'
    );
    // Executes the query using the submitted email and role.
    $stmt->execute([$email, $role]);

    // Retrieves the matching user record from the database.
    $user = $stmt->fetch();

    // Checks whether the account exists and whether the submitted password matches its stored hash.
    if (
        !$user ||
        !password_verify($password, $user['password_hash'])
    ) {
        // Returns HTTP 401 when the credentials or selected role are incorrect.
        json_out([
            'status' => 'error',
            'message' => 'Invalid email, password or role'
        ], 401);
    }

    // Creates a default profile name based on the selected role.
    $profile = [
        'name' => ucfirst($role)
    ];

    // Maps each supported user role to its corresponding profile database table.
    $tables = [
        'patient' => 'patients',
        'doctor' => 'doctors',
        'staff' => 'staff'
    ];

    // Gets the appropriate profile table for the current role.
    $table = $tables[$role] ?? null;

    // Retrieves additional profile information when the role has a separate profile table.
    if ($table) {

        // Prepares a query to find the profile connected to the authenticated user.
        $stmt = db()->prepare(
            "SELECT * FROM `$table` WHERE user_id = ?"
        );

        // Searches for the profile using the authenticated user's ID.
        $stmt->execute([$user['user_id']]);

        // Retrieves the matching profile information.
        if ($row = $stmt->fetch()) {

            // Extracts the first and last names from the profile.
            $firstName = $row['first_name'] ?? '';
            $lastName = $row['last_name'] ?? '';

            // Combines the first and last names into a single full name.
            $name = trim($firstName . ' ' . $lastName);

            // Updates the profile name if a valid name is available.
            if ($name !== '') {
                $profile['name'] = $name;
            }

            // Stores the patient ID or doctor ID when available.
            $profile['patient_id'] = $row['patient_id'] ?? null;
            $profile['doctor_id'] = $row['doctor_id'] ?? null;
        }
    }

    // Generates a new session ID to protect against session fixation attacks.
    session_regenerate_id(true);

    // Stores the authenticated user's information in the PHP session.
    $_SESSION['user'] = [
        'user_id' => $user['user_id'],
        'email' => $user['email'],
        'role' => $role
    ] + $profile;

    // Sends a successful login response containing the appropriate dashboard destination.
    json_out([
        'status' => 'success',
        'redirect' => 'dashboards/' . HOME[$role]
    ]);

    // Stops further PHP execution after sending the API response.
    exit;
}

/* =========================================================
   2. PAGE INITIALIZATION
========================================================= */

// Sets the response content type to HTML and UTF-8 encoding.
header('Content-Type: text/html; charset=utf-8');

// Checks whether a user is already logged in.
$current = $_SESSION['user']['role'] ?? null;

// Redirects an already authenticated user to their role-specific dashboard.
if ($current && isset(HOME[$current])) {

    header(
        'Location: ' . $ROOT . 'dashboards/' . HOME[$current]
    );

    exit;
}

// Defines the human-readable names displayed for different user roles.
$labels = [
    'patient' => 'Patient',
    'doctor' => 'Doctor',
    'staff' => 'Staff',
    'admin' => 'Administrator',
    'financial' => 'Finance',
    'datascientist' => 'Data Scientist',
    'insurance' => 'Insurance'
];

// Retrieves the available roles from the shared authentication configuration.
$roles = array_keys(HOME);

// Finds the position of the patient role in the available roles array.
$patientIndex = array_search('patient', $roles, true);

// Moves Patient to the first position without changing the order of the other roles.
if ($patientIndex !== false) {
    array_splice($roles, $patientIndex, 1);
    array_unshift($roles, 'patient');
}

// Creates a helper function to safely escape dynamic values before displaying them in HTML.
$e = fn($value) => htmlspecialchars(
    (string)$value,
    ENT_QUOTES,
    'UTF-8'
);

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <!-- Defines the character encoding used by the webpage. -->
    <meta charset="UTF-8">

    <!-- Makes the login page responsive on mobile devices and different screen sizes. -->
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Sets the title displayed in the browser tab. -->
    <title>Sign In | MediLink</title>

    <!-- Defines the browser theme color and webpage description. -->
    <meta name="theme-color" content="#0b2340">
    <meta name="description" content="Secure sign-in to MediLink healthcare management platform.">

    <!-- Establishes early connections to Google Fonts servers. -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <!-- Imports the Inter font family used throughout the login page. -->
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <style>

        /* =====================================================
           3. DESIGN SYSTEM
        ===================================================== */

        /* Defines reusable colors, typography, border radius and shadow variables. */
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --teal: #14b8a6;

            --navy: #0b2340;
            --navy-light: #143759;

            --background: #f3f7fc;
            --white: #ffffff;

            --text: #172b45;
            --muted: #718198;

            --border: #dce6f0;
            --danger: #dc4545;

            --radius: 16px;

            --font: 'Inter', system-ui, sans-serif;

            --shadow:
                0 20px 60px rgba(15, 35, 60, 0.09);
        }

        /* Removes default browser margins and padding and standardizes element sizing. */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        /* Sets the minimum page height and enables smooth scrolling. */
        html {
            min-height: 100%;
            scroll-behavior: smooth;
        }

        /* Defines the overall page typography, background and text appearance. */
        body {
            min-height: 100vh;
            font-family: var(--font);
            color: var(--text);
            background: var(--background);
            -webkit-font-smoothing: antialiased;
        }

        /* Makes buttons, input fields and dropdowns inherit the webpage font. */
        button,
        input,
        select {
            font: inherit;
        }

        /* Changes the cursor to indicate that buttons are clickable. */
        button {
            cursor: pointer;
        }

        /* Removes default underlines and inherits the surrounding text color for links. */
        a {
            text-decoration: none;
            color: inherit;
        }

        /* =====================================================
           4. MAIN LAYOUT
        ===================================================== */

        /* Creates the main two-column layout for the promotional panel and login form. */
        .shell {
            min-height: 100vh;

            display: grid;

            grid-template-columns:
                minmax(0, 1.08fr)
                minmax(0, 0.92fr);
        }

        /* =====================================================
           5. LEFT HERO SECTION
        ===================================================== */

        /* Styles the left promotional section with a dark healthcare-themed background. */
        .visual-panel {
            position: relative;

            display: flex;
            flex-direction: column;
            justify-content: space-between;

            min-height: 100vh;

            padding:
                42px clamp(28px, 5vw, 76px);

            overflow: hidden;

            color: white;

            background:
                radial-gradient(
                    circle at 15% 15%,
                    rgba(37, 99, 235, 0.30),
                    transparent 35%
                ),
                radial-gradient(
                    circle at 85% 85%,
                    rgba(20, 184, 166, 0.20),
                    transparent 35%
                ),
                linear-gradient(
                    145deg,
                    #071a31,
                    #0b2949 55%,
                    #103b59
                );
        }

        /* Adds a decorative grid pattern over the left panel. */
        .visual-panel::before {
            content: "";

            position: absolute;

            inset: 0;

            background-image:
                linear-gradient(
                    rgba(255,255,255,0.035) 1px,
                    transparent 1px
                ),
                linear-gradient(
                    90deg,
                    rgba(255,255,255,0.035) 1px,
                    transparent 1px
                );

            background-size: 42px 42px;

            pointer-events: none;
        }

        /* Creates decorative circular outlines in the background. */
        .visual-panel::after {
            content: "";

            position: absolute;

            width: 420px;
            height: 420px;

            right: -190px;
            top: 20%;

            border-radius: 50%;

            border: 1px solid rgba(255,255,255,0.08);

            box-shadow:
                0 0 0 45px rgba(255,255,255,0.02),
                0 0 0 90px rgba(255,255,255,0.015);

            pointer-events: none;
        }

        /* Keeps the left panel content above its decorative background elements. */
        .visual-inner {
            position: relative;
            z-index: 1;

            display: flex;
            flex-direction: column;

            height: 100%;
        }

        /* Styles the MediLink brand name and logo alignment. */
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;

            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        /* Creates the colored square background behind the MediLink logo. */
        .brand-symbol {
            width: 44px;
            height: 44px;

            display: grid;
            place-items: center;

            border-radius: 13px;

            color: white;

            background:
                linear-gradient(
                    135deg,
                    #14b8a6,
                    #0d9488
                );

            box-shadow:
                0 8px 25px rgba(20,184,166,0.25);
        }

        /* Controls the dimensions of the logo SVG. */
        .brand-symbol svg {
            width: 25px;
            height: 25px;
        }

        /* Sets the brand text color to white. */
        .brand span:last-child {
            color: white;
        }

        /* Styles the small subtitle underneath the MediLink brand name. */
        .brand small {
            display: block;

            color: #91a9c1;

            font-size: 0.65rem;
            font-weight: 500;

            letter-spacing: 2px;
            text-transform: uppercase;
        }

        /* Styles and positions the main promotional text in the left panel. */
        .hero-content {
            max-width: 610px;

            margin: auto 0;

            padding: 50px 0;
        }

        /* Creates the small label above the main promotional heading. */
        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;

            padding: 8px 13px;

            border: 1px solid rgba(255,255,255,0.13);
            border-radius: 30px;

            color: #a9c7e0;

            background: rgba(255,255,255,0.055);

            font-size: 0.76rem;
            font-weight: 600;

            letter-spacing: 1px;
            text-transform: uppercase;

            margin-bottom: 27px;
        }

        /* Creates the small teal indicator beside the promotional label. */
        .eyebrow-dot {
            width: 7px;
            height: 7px;

            border-radius: 50%;

            background: var(--teal);

            box-shadow:
                0 0 12px rgba(20,184,166,0.9);
        }

        /* Controls the typography and spacing of the main promotional heading. */
        .hero-title {
            max-width: 610px;

            color: #ffffff;

            font-size: clamp(2.4rem, 4.3vw, 4.1rem);

            font-weight: 800;

            line-height: 1.12;

            letter-spacing: -2.3px;
        }

        /* Highlights a selected phrase in the promotional heading using teal. */
        .hero-title span {
            color: #40d5c2;
        }

        /* Styles the descriptive paragraph below the main heading. */
        .hero-description {
            max-width: 470px;

            margin-top: 23px;

            color: #a5bad0;

            font-size: 1.02rem;

            line-height: 1.8;
        }

        /* =====================================================
           6. ECG ANIMATION CARD
        ===================================================== */

        /* Creates the glass-style card that contains the animated ECG waveform. */
        .wave-card {
            position: relative;

            margin-top: 38px;

            padding: 19px 20px 12px;

            border: 1px solid rgba(255,255,255,0.11);

            border-radius: 17px;

            background:
                linear-gradient(
                    120deg,
                    rgba(255,255,255,0.09),
                    rgba(255,255,255,0.025)
                );

            backdrop-filter: blur(12px);

            box-shadow:
                0 18px 45px rgba(0,0,0,0.15);

            animation: floatCard 4.5s ease-in-out infinite;
        }

        /* Defines the floating animation of the ECG card. */
        @keyframes floatCard {
            0%, 100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-5px);
            }
        }

        /* Arranges the ECG card heading and connection status. */
        .wave-header {
            display: flex;
            align-items: center;
            justify-content: space-between;

            color: #d6e5f3;

            font-size: 0.77rem;
            font-weight: 600;
        }

        /* Aligns the small indicator and healthcare technology label. */
        .wave-label {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Styles the indicator inside the ECG card heading. */
        .wave-label span {
            width: 7px;
            height: 7px;

            border-radius: 50%;

            background: var(--teal);
        }

        /* Gives the Connected status a teal appearance. */
        .wave-status {
            color: #6fe0d1;
        }

        /* Defines the canvas area where JavaScript draws the ECG waveform. */
        #ecg {
            display: block;

            width: 100%;
            height: 105px;

            margin-top: 10px;
        }

        /* Creates a three-column layout for the platform feature highlights. */
        .feature-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);

            gap: 12px;

            margin-top: 25px;
        }

        /* Aligns each feature icon with its descriptive text. */
        .feature {
            display: flex;
            align-items: center;
            gap: 9px;

            color: #b8cbe0;

            font-size: 0.76rem;
            font-weight: 500;
        }

        /* Sets the size and color of the feature SVG icons. */
        .feature svg {
            width: 17px;
            height: 17px;

            flex-shrink: 0;

            color: #42d4c1;
        }

        /* Styles the copyright information at the bottom of the promotional panel. */
        .visual-footer {
            position: relative;
            z-index: 1;

            color: #809bb6;

            font-size: 0.75rem;
        }

        /* =====================================================
           7. RIGHT LOGIN PANEL
        ===================================================== */

        /* Centers the login form vertically and horizontally in the right panel. */
        .auth-panel {
            min-height: 100vh;

            display: grid;
            place-items: center;

            padding: 45px 30px;

            background: var(--background);
        }

        /* Sets the maximum width of the login form and adds an entrance animation. */
        .auth-container {
            width: 100%;
            max-width: 440px;

            animation: appear 0.65s ease both;
        }

        /* Defines the login form's entrance animation. */
        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Hides the mobile-specific brand until a responsive breakpoint requires it. */
        .mobile-brand {
            display: none;
        }

        /* Adds spacing below the welcome heading section. */
        .welcome {
            margin-bottom: 31px;
        }

        /* Styles the small Welcome Back label. */
        .welcome-tag {
            margin-bottom: 12px;

            color: var(--primary);

            font-size: 0.76rem;
            font-weight: 700;

            letter-spacing: 1.3px;
            text-transform: uppercase;
        }

        /* Styles the main login heading. */
        .welcome h2 {
            color: #142b45;

            font-size: clamp(2rem, 3vw, 2.5rem);

            font-weight: 800;

            letter-spacing: -1.4px;
        }

        /* Styles the explanatory text underneath the login heading. */
        .welcome p {
            margin-top: 9px;

            color: var(--muted);

            font-size: 0.92rem;

            line-height: 1.7;
        }

        /* =====================================================
           8. FORM FIELDS
        ===================================================== */

        /* Adds vertical spacing between the role, email and password fields. */
        .field {
            margin-bottom: 21px;
        }

        /* Styles the labels displayed above each form field. */
        .field label {
            display: block;

            margin-bottom: 9px;

            color: #253e59;

            font-size: 0.85rem;
            font-weight: 700;
        }

        /* Provides a positioning reference for the input icons and password button. */
        .input-wrap {
            position: relative;
        }

        /* Positions the SVG icons inside the input fields. */
        .input-icon {
            position: absolute;

            left: 15px;
            top: 50%;

            transform: translateY(-50%);

            width: 19px;
            height: 19px;

            color: #92a3b8;

            pointer-events: none;
        }

        /* Applies common styling to the email input, password input and role dropdown. */
        .input-wrap input,
        .input-wrap select {
            width: 100%;
            height: 55px;

            padding: 0 16px 0 46px;

            border: 1px solid var(--border);
            border-radius: 12px;

            color: var(--text);

            background: white;

            font-size: 0.9rem;

            outline: none;

            transition:
                border-color 0.2s,
                box-shadow 0.2s,
                background 0.2s;
        }

        /* Changes the placeholder text color inside input fields. */
        .input-wrap input::placeholder {
            color: #a6b3c2;
        }

        /* Customizes the appearance of the role dropdown. */
        .input-wrap select {
            appearance: none;

            padding-right: 45px;

            cursor: pointer;

            background-image:
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='%23718498' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");

            background-repeat: no-repeat;

            background-position: right 17px center;
        }

        /* Highlights an input field when the user clicks or focuses on it. */
        .input-wrap input:focus,
        .input-wrap select:focus {
            border-color: var(--primary);

            background: #ffffff;

            box-shadow:
                0 0 0 4px rgba(37,99,235,0.10);
        }

        /* Highlights fields that JavaScript has marked as invalid. */
        .input-wrap [aria-invalid="true"] {
            border-color: var(--danger) !important;

            box-shadow:
                0 0 0 4px rgba(220,69,69,0.09);
        }

        /* Password button */

        /* Adds extra right-side space inside the password field for the Show/Hide button. */
        .password-input {
            padding-right: 82px !important;
        }

        /* Positions and styles the Show/Hide password button. */
        .toggle {
            position: absolute;

            right: 8px;
            top: 8px;

            height: 39px;

            padding: 0 12px;

            border: 0;
            border-radius: 8px;

            color: var(--primary);

            background: transparent;

            font-size: 0.8rem;
            font-weight: 700;
        }

        /* Adds a light background when the user hovers over the password button. */
        .toggle:hover {
            background: #eff5ff;
        }

        /* Displays a visible focus outline when navigating with a keyboard. */
        .toggle:focus-visible {
            outline: 2px solid var(--primary);
        }

        /* =====================================================
           9. ERROR MESSAGE
        ===================================================== */

        /* Defines the default hidden appearance of login error messages. */
        .msg {
            display: none;

            margin-bottom: 18px;

            padding: 13px 15px;

            border: 1px solid #f2caca;
            border-radius: 11px;

            color: #b52b2b;

            background: #fff0f0;

            font-size: 0.86rem;
            line-height: 1.5;
        }

        /* Makes the error message visible when JavaScript adds the show class. */
        .msg.show {
            display: block;

            animation: messageIn 0.2s ease;
        }

        /* Defines the appearance animation for error messages. */
        @keyframes messageIn {
            from {
                opacity: 0;
                transform: translateY(-4px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* =====================================================
           10. SIGN IN BUTTON
        ===================================================== */

        /* Styles the main login submission button. */
        .submit {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;

            width: 100%;
            height: 56px;

            border: none;
            border-radius: 12px;

            color: white;

            background:
                linear-gradient(
                    110deg,
                    #2563eb,
                    #1d4ed8
                );

            box-shadow:
                0 9px 22px rgba(37,99,235,0.22);

            font-size: 0.95rem;
            font-weight: 700;

            transition:
                transform 0.2s,
                box-shadow 0.2s,
                background 0.2s;
        }

        /* Adds a hover effect to the login button. */
        .submit:hover {
            transform: translateY(-2px);

            box-shadow:
                0 13px 27px rgba(37,99,235,0.30);
        }

        /* Removes the raised effect when the button is actively clicked. */
        .submit:active {
            transform: translateY(0);
        }

        /* Adds a keyboard-accessible focus outline to the login button. */
        .submit:focus-visible {
            outline: 3px solid #93b4ff;
            outline-offset: 3px;
        }

        /* Makes the login button appear inactive while a request is processing. */
        .submit:disabled {
            opacity: 0.7;
            cursor: progress;
            transform: none;
        }

        /* Controls the arrow icon displayed inside the login button. */
        .submit svg {
            width: 19px;
            height: 19px;
        }

        /* =====================================================
           11. REGISTER LINK AND FOOTER
        ===================================================== */

        /* Centers the registration link underneath the login form. */
        .alt {
            margin-top: 25px;

            text-align: center;

            color: var(--muted);

            font-size: 0.88rem;
        }

        /* Highlights the Create an account link. */
        .alt a {
            color: var(--primary);

            font-weight: 700;

            transition: color 0.2s;
        }

        /* Changes the registration link appearance when hovered. */
        .alt a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        /* Aligns the security message and its icon below the registration link. */
        .security-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;

            margin-top: 35px;

            color: #8a9bb0;

            font-size: 0.76rem;
        }

        /* Sets the size and color of the security icon. */
        .security-note svg {
            width: 15px;
            height: 15px;

            color: #14a58f;
        }

        /* =====================================================
           12. RESPONSIVE DESIGN
        ===================================================== */

        /* Adjusts the two-column layout for medium-sized screens. */
        @media (max-width: 1000px) {

            .shell {
                grid-template-columns:
                    minmax(0, 1fr)
                    minmax(0, 1fr);
            }

            .visual-panel {
                padding: 35px 30px;
            }

            .hero-title {
                font-size: 2.8rem;
            }

            /* Stacks the feature highlights vertically on medium screens. */
            .feature-row {
                grid-template-columns: 1fr;
                gap: 10px;
            }

        }

        /* Changes the login page into a single-column layout on smaller screens. */
        @media (max-width: 800px) {

            .shell {
                grid-template-columns: 1fr;
            }

            .visual-panel {
                min-height: auto;

                padding: 25px 25px 30px;
            }

            .hero-content {
                padding: 42px 0 10px;
            }

            .hero-title {                max-width: 650px;

                font-size: 2.5rem;
            }

            .hero-description {
                margin-top: 14px;
            }

            .wave-card {
                margin-top: 25px;
            }

            /* Restores the three-column feature layout on tablet screens. */
            .feature-row {
                grid-template-columns: repeat(3, 1fr);
            }

            /* Hides the copyright footer on smaller screens. */
            .visual-footer {
                display: none;
            }

            /* Removes the full-screen height requirement from the login panel. */
            .auth-panel {
                min-height: auto;

                padding: 48px 24px;
            }

        }

        /* Adjusts typography, spacing and layout for mobile phones. */
        @media (max-width: 480px) {

            .visual-panel {
                padding: 22px 20px;
            }

            .brand {
                font-size: 1.08rem;
            }

            .hero-content {
                padding: 32px 0 5px;
            }

            .hero-title {
                font-size: 2.1rem;
                letter-spacing: -1px;
            }

            .hero-description {
                font-size: 0.88rem;
            }

            .wave-card {
                padding: 14px;
            }

            /* Reduces the ECG canvas height on mobile devices. */
            #ecg {
                height: 80px;
            }

            /* Displays feature highlights vertically on narrow screens. */
            .feature-row {
                grid-template-columns: 1fr;
            }

            .auth-panel {
                padding: 38px 20px;
            }

            .welcome h2 {
                font-size: 2rem;
            }

        }

        /* =====================================================
           13. REDUCED MOTION ACCESSIBILITY
        ===================================================== */

        /* Reduces animations for users who prefer reduced motion. */
        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }

        }

    </style>

</head>

<body>

<!-- Main container holding the promotional section and login form. -->
<div class="shell">

    <!-- ================================================
         LEFT HERO PANEL
    ================================================= -->

    <!-- Displays MediLink branding, platform information and ECG animation. -->
    <aside class="visual-panel">

        <div class="visual-inner">

            <!-- MediLink brand and homepage navigation link. -->

            <a href="<?= $ROOT ?>index.html" class="brand">

                <span class="brand-symbol">

                    <!-- SVG creates the medical plus symbol in the brand logo. -->
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.5"
                        stroke-linecap="round"
                    >
                        <path d="M12 5v14M5 12h14"/>
                    </svg>

                </span>

                <!-- Displays the platform name and its subtitle. -->
                <span>
                    MediLink
                    <small>Healthcare Management</small>
                </span>

            </a>


            <!-- Main promotional content of the login page. -->

            <div class="hero-content">

                <!-- Identifies MediLink as a connected healthcare platform. -->
                <div class="eyebrow">

                    <span class="eyebrow-dot"></span>

                    Connected Healthcare Platform

                </div>


                <!-- Main heading introducing the healthcare platform. -->
                <h1 class="hero-title">

                    Better care starts with

                    <span>better connection.</span>

                </h1>


                <!-- Brief description of the purpose and features of MediLink. -->
                <p class="hero-description">

                    One secure platform connecting patients,
                    doctors and healthcare professionals.
                    Manage care, records and daily operations
                    through your dedicated workspace.

                </p>


                <!-- ECG animation card. -->

                <div class="wave-card">

                    <div class="wave-header">

                        <!-- Displays the healthcare technology label. -->
                        <div class="wave-label">

                            <span></span>

                            Healthcare Technology

                        </div>

                        <!-- Displays the connection status. -->
                        <div class="wave-status">
                            Connected
                        </div>

                    </div>

                    <!-- JavaScript uses this canvas to draw the animated ECG waveform. -->
                    <canvas
                        id="ecg"
                        aria-hidden="true"
                    ></canvas>

                </div>


                <!-- Highlights three important MediLink platform features. -->

                <div class="feature-row">

                    <!-- Feature 1: Secure Access. -->
                    <div class="feature">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>

                        Secure Access

                    </div>


                    <!-- Feature 2: Role-Based Workspaces. -->
                    <div class="feature">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M5 21a7 7 0 0 1 14 0"/>
                        </svg>

                        Role-Based Workspaces

                    </div>


                    <!-- Feature 3: Connected Care. -->
                    <div class="feature">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path d="M3 12h4l3-8 4 16 3-8h4"/>
                        </svg>

                        Connected Care

                    </div>

                </div>

            </div>


            <!-- Displays the current year and MediLink copyright information. -->
            <div class="visual-footer">

                © <?= date('Y') ?> MediLink. All rights reserved.

            </div>

        </div>

    </aside>


    <!-- ================================================
         RIGHT LOGIN PANEL
    ================================================= -->

    <!-- Contains the actual login form and account access information. -->
    <main class="auth-panel">

        <div class="auth-container">

            <!-- Welcome message displayed above the login form. -->
            <div class="welcome">

                <div class="welcome-tag">
                    Welcome Back
                </div>

                <h2>Sign in to MediLink</h2>

                <p>
                    Access your workspace by selecting your role
                    and entering your account details.
                </p>

            </div>


            <!-- Login form: JavaScript handles submission without a page reload. -->

            <form id="form" novalidate>

                <!-- ROLE SELECTION -->

                <div class="field">

                    <label for="role">
                        Select your role
                    </label>

                    <div class="input-wrap">

                        <!-- SVG user icon for the role dropdown. -->
                        <svg
                            class="input-icon"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M5 21a7 7 0 0 1 14 0"/>
                        </svg>


                        <!-- Dynamically generates role options using PHP. -->
                        <select
                            id="role"
                            name="role"
                            required
                        >

                            <?php foreach ($roles as $r): ?>

                                <!-- Escapes role values and displays their readable labels. -->
                                <option value="<?= $e($r) ?>">
                                    <?= $e($labels[$r] ?? ucfirst($r)) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <!-- EMAIL ADDRESS -->

                <div class="field">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="input-wrap">

                        <!-- SVG envelope icon for the email field. -->
                        <svg
                            class="input-icon"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <rect x="3" y="5" width="18" height="14" rx="2"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>

                        <!-- Accepts the user's registered email address. -->
                        <input
                            id="email"
                            name="email"
                            type="email"
                            autocomplete="username"
                            placeholder="name@hospital.com"
                            required
                        >

                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="field">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrap">

                        <!-- SVG lock icon for the password field. -->
                        <svg
                            class="input-icon"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <rect x="3" y="11" width="18" height="11" rx="2"/>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>

                        <!-- Accepts the user's account password. -->
                        <input
                            id="password"
                            name="password"
                            class="password-input"
                            type="password"
                            autocomplete="current-password"
                            placeholder="Enter your password"
                            required
                        >

                        <!-- Toggles password visibility through JavaScript. -->
                        <button
                            type="button"
                            class="toggle"
                            id="toggle"
                            aria-label="Show password"
                            aria-pressed="false"
                        >
                            Show
                        </button>

                    </div>

                </div>


                <!-- ERROR MESSAGE -->

                <!-- JavaScript displays validation and authentication errors here. -->
                <div
                    class="msg"
                    id="msg"
                    role="alert"
                    aria-live="assertive"
                ></div>


                <!-- SUBMIT BUTTON -->

                <!-- Submits the login form and starts authentication. -->
                <button
                    class="submit"
                    id="submit"
                    type="submit"
                >

                    <span>Sign in to your account</span>

                    <!-- Arrow icon indicating the login action. -->
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>

                </button>

            </form>


            <!-- Provides a navigation link for users who do not have an account. -->
            <p class="alt">

                New to MediLink?

                <a href="register.php">
                    Create an account
                </a>

            </p>


            <!-- Displays the security information underneath the login form. -->
            <div class="security-note">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>

                Your account is protected by secure authentication.

            </div>

        </div>

    </main>

</div>


<!-- ================================================
     14. JAVASCRIPT
================================================= -->

<script>

// Receives the relative root directory from PHP and safely converts it into JavaScript.
const ROOT = <?= json_encode(
    $ROOT,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;

// Creates a short helper function to select HTML elements by their IDs.
const $ = id => document.getElementById(id);

// Stores references to the login form and error message container.
const form = $('form');
const msg = $('msg');

// Stores references to the email and password input fields.
const email = $('email');
const pass = $('password');

// Stores a reference to the login submit button.
const btn = $('submit');


// -------------------------------------------------
// Display errors
// -------------------------------------------------

// Displays an error message and optionally highlights the related input field.
function fail(message, field = null) {

    // Places the error text inside the message container.
    msg.textContent = message;

    // Makes the error message visible.
    msg.classList.add('show');

    // Removes the invalid status from previously highlighted fields.
    document.querySelectorAll('[aria-invalid="true"]')
        .forEach(element => {
            element.removeAttribute('aria-invalid');
        });

    // Highlights and focuses the input field when one is provided.
    if (field) {

        field.setAttribute('aria-invalid', 'true');

        field.focus();
    }

}


// -------------------------------------------------
// Clear errors
// -------------------------------------------------

// Removes the displayed error message and clears invalid field indicators.
function clear() {

    // Clears the error text.
    msg.textContent = '';

    // Hides the error message container.
    msg.classList.remove('show');

    // Removes invalid status from all previously highlighted inputs.
    document.querySelectorAll('[aria-invalid="true"]')
        .forEach(element => {
            element.removeAttribute('aria-invalid');
        });

}


// Adds input and change event listeners to clear errors when users edit their information.
[email, pass, $('role')].forEach(element => {

    element.addEventListener('input', clear);

    element.addEventListener('change', clear);

});


// -------------------------------------------------
// Password visibility
// -------------------------------------------------

// Adds click functionality to the Show/Hide password button.
$('toggle').addEventListener('click', function () {

    // Checks whether the password is currently hidden.
    const show = pass.type === 'password';

    // Changes the password field between hidden and visible text.
    pass.type = show ? 'text' : 'password';

    // Updates the button label.
    this.textContent = show ? 'Hide' : 'Show';

    // Updates the accessibility state of the button.
    this.setAttribute(
        'aria-pressed',
        String(show)
    );

    // Updates the accessibility label according to the current password visibility.
    this.setAttribute(
        'aria-label',
        show ? 'Hide password' : 'Show password'
    );

});


// -------------------------------------------------
// LOGIN SUBMISSION
// Backend request structure is preserved.
// -------------------------------------------------

// Handles the login form submission asynchronously without refreshing the page.
form.addEventListener('submit', async event => {

    // Prevents the browser's default form submission and page reload.
    event.preventDefault();

    // Clears any previous validation messages.
    clear();

    // Collects the user's email, password and selected role.
    const payload = {

        email: email.value.trim(),

        password: pass.value,

        role: $('role').value

    };


    // Checks whether the email field is empty.
    if (!payload.email) {

        fail('Please enter your email address.', email);

        return;

    }


    // Checks whether the entered email follows a valid email format.
    if (!email.validity.valid) {

        fail('Please enter a valid email address.', email);

        return;

    }


    // Checks whether the password field is empty.
    if (!payload.password) {

        fail('Please enter your password.', pass);

        return;

    }


    // Disables the submit button to prevent multiple login requests.
    btn.disabled = true;

    // Changes the button text while authentication is processing.
    btn.querySelector('span').textContent = 'Signing in...';

    // Tracks whether the browser is being redirected after successful login.
    let redirecting = false;


    try {

        // Sends the login information to the current PHP endpoint using Fetch API.
        const response = await fetch(
            location.pathname + location.search,
            {
                method: 'POST',

                // Specifies that the request and response use JSON.
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },

                // Includes the current PHP session cookie in the request.
                credentials: 'same-origin',

                // Converts the JavaScript payload object into JSON.
                body: JSON.stringify(payload)
            }
        );


        // Reads the server's JSON response.
        // An empty object is used if the response cannot be parsed.
        const data = await response.json().catch(() => ({}));


        // Checks whether authentication succeeded and a dashboard URL was returned.
        if (
            response.ok &&
            data.status === 'success' &&
            data.redirect
        ) {

            // Updates the button text to indicate successful authentication.
            btn.querySelector('span').textContent = 'Signed in successfully';

            // Marks the request as preparing to redirect.
            redirecting = true;

            // Removes leading slashes from the server-provided redirect path.
            const redirect = String(data.redirect).replace(/^\/+/, '');

            // Redirects the authenticated user to their role-specific dashboard.
            window.location.assign(ROOT + redirect);

            return;

        }


        // Displays the server error or a default login failure message.
        fail(
            data.message ||
            'Sign-in failed. Check your email, password and selected role.'
        );

    } catch (error) {

        // Handles network failures or situations where the server cannot be reached.
        fail(
            'Cannot reach the server. Please check your connection and try again.'
        );

        // Logs the technical error in the browser console for debugging.
        console.error('MediLink login error:', error);

    } finally {

        // Restores the login button when the browser is not redirecting.
        if (!redirecting) {

            // Enables the submit button again.
            btn.disabled = false;

            // Restores the original button text.
            btn.querySelector('span').textContent =
                'Sign in to your account';

        }

    }

});


// =================================================
// ECG ANIMATION
// Small animated visual, not an external video.
// =================================================

// Creates a self-executing function for the ECG animation.
(function () {

    // Selects the ECG canvas element from the webpage.
    const canvas = $('ecg');

    // Stops execution if the canvas does not exist.
    if (!canvas) return;

    // Gets the 2D drawing context used to draw the ECG waveform.
    const context = canvas.getContext('2d');

    // Stops execution if the browser cannot provide a drawing context.
    if (!context) return;

    // Checks whether the user prefers reduced motion.
    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // Stores the canvas width.
    let width = 0;

    // Stores the canvas height.
    let height = 0;

    // Controls the horizontal movement of the ECG waveform.
    let offset = 40;

    // Stores the previous animation frame timestamp.
    let previousTime = 0;

    // Stores the current animation frame ID.
    let animationId = null;


    // ECG waveform.

    // Calculates a Gaussian curve used to construct the ECG heartbeat shape.
    function gaussian(value, mean, spread) {

        return Math.exp(
            -Math.pow((value - mean) / spread, 2)
        );

    }


    // Combines several Gaussian curves to simulate an ECG heartbeat pattern.
    function heartbeat(position) {

        return (

            // Represents the small P wave.
            0.14 * gaussian(position, 0.16, 0.035)

            // Represents the downward Q wave.
            - 0.14 * gaussian(position, 0.30, 0.010)

            // Represents the upward R wave.
            + gaussian(position, 0.33, 0.011)

            // Represents the downward S wave.
            - 0.28 * gaussian(position, 0.365, 0.012)

            // Represents the T wave.
            + 0.26 * gaussian(position, 0.60, 0.060)

        );

    }


    // Responsive canvas sizing.

    // Adjusts canvas dimensions according to the available screen size and pixel density.
    function resizeCanvas() {

        // Limits device pixel ratio to avoid unnecessarily large canvas rendering.
        const ratio = Math.min(
            window.devicePixelRatio || 1,
            2
        );

        // Reads the actual displayed canvas width.
        width = canvas.clientWidth;

        // Reads the actual displayed canvas height.
        height = canvas.clientHeight;

        // Sets the internal canvas width using device pixel ratio.
        canvas.width = Math.round(width * ratio);

        // Sets the internal canvas height using device pixel ratio.
        canvas.height = Math.round(height * ratio);

        // Adjusts the drawing coordinate system for high-resolution displays.
        context.setTransform(
            ratio,
            0,
            0,
            ratio,
            0,
            0
        );

        // Redraws the waveform after resizing.
        draw();

    }


    // Draw waveform.

    // Clears the canvas and draws the ECG waveform.
    function draw() {

        // Stops drawing if the canvas dimensions are unavailable.
        if (!width || !height) return;

        // Clears the previous drawing.
        context.clearRect(
            0,
            0,
            width,
            height
        );


        // Determines the horizontal width of one heartbeat cycle.
        const beatWidth = Math.max(
            220,
            width * 0.42
        );

        // Determines the vertical center position of the waveform.
        const middle = height * 0.62;

        // Controls the vertical height of the heartbeat waveform.
        const amplitude = height * 0.50;


        // Creates a horizontal color gradient for the ECG line.
        const gradient = context.createLinearGradient(
            0,
            0,
            width,
            0
        );

        // Makes the left side of the ECG line transparent.
        gradient.addColorStop(
            0,
            'rgba(20,184,166,0)'
        );

        // Adds teal color to the middle of the waveform.
        gradient.addColorStop(
            0.55,
            'rgba(20,184,166,0.95)'
        );

        // Adds a brighter teal color to the right side.
        gradient.addColorStop(
            1,
            '#70eee0'
        );


        // Applies the gradient to the ECG line.
        context.strokeStyle = gradient;

        // Sets the thickness of the ECG line.
        context.lineWidth = 2.5;

        // Smooths the corners of the waveform.
        context.lineJoin = 'round';

        // Starts a new drawing path.
        context.beginPath();


        // Stores the current vertical drawing position.
        let y = middle;


        // Draws the ECG waveform across the entire canvas.
        for (let x = 0; x <= width; x += 2) {

            // Calculates the position within the repeating heartbeat cycle.
            const position =
                (((x + offset) % beatWidth) + beatWidth) % beatWidth
                / beatWidth;

            // Calculates the vertical position using the heartbeat function.
            y = middle - heartbeat(position) * amplitude;

            // Moves the drawing cursor to the first waveform point.
            if (x === 0) {

                context.moveTo(x, y);

            } else {

                // Connects each waveform point to create the ECG line.
                context.lineTo(x, y);

            }

        }


        // Draws the complete ECG waveform.
        context.stroke();


        // Moving endpoint.

        // Sets the color of the small indicator at the end of the waveform.
        context.fillStyle = '#b7fff4';

        // Starts drawing the endpoint circle.
        context.beginPath();

        // Creates a small circle at the right edge of the ECG waveform.
        context.arc(
            width - 3,
            y,
            4,
            0,
            Math.PI * 2
        );

        // Fills the endpoint circle with the selected color.
        context.fill();

    }


    // Animation loop.

    // Continuously updates the waveform position using animation frames.
    function animate(time) {

        // Stops the animation while the browser tab is hidden.
        if (document.hidden) {

            animationId = null;

            return;

        }

        // Calculates the time passed since the previous animation frame.
        const delta = previousTime
            ? time - previousTime
            : 16;

        // Updates the timestamp for the next animation frame.
        previousTime = time;

        // Moves the waveform horizontally based on elapsed time.
        offset += delta * 0.09;

        // Redraws the waveform at its new position.
        draw();

        // Requests the next browser animation frame.
        animationId = requestAnimationFrame(animate);

    }


    // Starts the ECG animation when motion is allowed and no animation is running.
    function startAnimation() {

        if (reducedMotion || animationId !== null) return;

        animationId = requestAnimationFrame(animate);

    }


    // Stops the current animation and resets its timing information.
    function stopAnimation() {

        if (animationId !== null) {

            // Cancels the scheduled animation frame.
            cancelAnimationFrame(animationId);

            animationId = null;

        }

        // Resets the previous animation timestamp.
        previousTime = 0;

    }


    // Recalculates canvas dimensions whenever the browser window is resized.
    window.addEventListener(
        'resize',
        resizeCanvas
    );


    // Pauses the ECG animation when the browser tab becomes hidden and resumes it when visible.
    document.addEventListener(
        'visibilitychange',
        () => {

            if (document.hidden) {

                stopAnimation();

            } else {

                startAnimation();

            }

        }
    );


    // Initializes the canvas dimensions and draws the first ECG waveform.
    resizeCanvas();

    // Starts continuous animation unless the user prefers reduced motion.
    if (!reducedMotion) {

        startAnimation();

    }

})();

</script>

</body>
</html>