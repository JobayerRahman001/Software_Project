<?php
// ================================================================
// MediLink - PATIENT REGISTRATION PAGE
// ================================================================
//
// This file handles the registration of new patient accounts.
//
// It has two main responsibilities:
//
// POST (JSON):
// Receives registration information from the frontend JavaScript,
// validates the submitted data, and creates a new patient account
// in the MediLink database.
//
// GET (browser):
// Displays the patient registration page when someone opens
// the registration URL through a browser.
//
// IMPORTANT:
// Public self-registration is restricted to patients.
// Other account types, such as admin, doctor, staff, and other
// professional roles, must be created through the appropriate
// administrative process.
//
// File location: <project>/api/auth/register.php

// Loads the shared authentication file.
//
// auth.php provides the session initialization, database configuration,
// and helper functions required by this registration API.
//
// The relative path '../../includes/auth.php' moves two directory
// levels upward from the current api/auth folder and then enters
// the includes folder.
//
// require_once ensures that the authentication file is included
// only once during the execution of this PHP script.
require_once '../../includes/auth.php';

/* ---------------------------------------------------------------- API */

// ================================================================
// 1. REGISTRATION API - PROCESSING PATIENT REGISTRATION
// ================================================================

// Checks the HTTP request method used to access this PHP file.
//
// $_SERVER['REQUEST_METHOD'] contains the method of the current request.
//
// POST is used when the frontend submits the patient's registration
// information to the server.
//
// The condition ensures that the registration-processing code
// executes only when the server receives a POST request.
//
// A normal browser request to display a registration page generally
// uses GET, which is handled separately later in the file.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Reads the raw JSON data submitted by the frontend.
    //
    // body() is a custom helper function defined in auth.php.
    // It reads the request body using php://input and attempts
    // to decode the JSON data into a PHP associative array.
    //
    // For example, the frontend may submit information like:
    //
    // {
    //     "full_name": "John Smith",
    //     "email": "john@example.com",
    //     "password": "mypassword",
    //     "date_of_birth": "2000-05-15",
    //     "gender": "Male"
    // }
    //
    // After decoding, the submitted values can be accessed
    // through array keys such as $in['full_name'] and $in['email'].
    //
    // The decoded registration information is stored in $in.
    $in = body();

    // ============================================================
    // 2. REQUIRED FIELD VALIDATION
    // ============================================================
    //
    // Checks whether the user has provided all mandatory
    // registration information.
    //
    // foreach() loops through the list of required field names:
    //
    // full_name     - Patient's complete name.
    // email         - Patient's email address.
    // password      - Password for the new account.
    // date_of_birth - Patient's date of birth.
    // gender        - Patient's gender information.
    //
    // During each iteration, the current field name is stored in $f.
    //
    // empty($in[$f]) checks whether the corresponding field is missing
    // or contains an empty value.
    //
    // If a required field is empty, json_out() immediately sends
    // an error response and stops further execution.
    //
    // "$f is required" dynamically creates an error message
    // using the name of the field that is missing.
    //
    // HTTP 400 means Bad Request.
    // It indicates that the submitted registration information
    // is incomplete or invalid.
    foreach (['full_name', 'email', 'password', 'date_of_birth', 'gender'] as $f) {
        if (empty($in[$f])) json_out(['status' => 'error', 'message' => "$f is required"], 400);
    }

    // ============================================================
    // 3. PASSWORD LENGTH VALIDATION
    // ============================================================
    //
    // Performs server-side password length validation.
    //
    // strlen() calculates the length of the submitted password
    // in bytes.
    //
    // If the password length is less than 6, the condition becomes true.
    //
    // In that situation, json_out() returns an error response
    // explaining that the password must contain at least 6 characters.
    //
    // HTTP 400 indicates that the submitted password does not
    // satisfy the application's registration requirement.
    //
    // This validation is performed on the server even if the frontend
    // already checks password length, because client-side validation
    // can be bypassed by directly sending requests to the API.
    if (strlen($in['password']) < 6) json_out(['status' => 'error', 'message' => 'Password must be at least 6 characters'], 400);

    // ============================================================
    // 4. FULL NAME PROCESSING
    // ============================================================
    //
    // Separates the patient's full name into two parts:
    // first name and last name.
    //
    // Example:
    // Input: "John Smith"
    // First name: "John"
    // Last name: "Smith"
    //
    // trim():
    // Removes unnecessary whitespace from the beginning
    // and end of the submitted full name.
    //
    // explode(' ', ..., 2):
    // Splits the name using a space as the separator.
    // The third argument, 2, limits the result to a maximum
    // of two parts.
    //
    // This means the first part becomes the first name,
    // while the remaining text becomes the last name.
    //
    // array_pad(..., 2, ''):
    // Ensures that the resulting array contains at least
    // two elements.
    // If the user enters only one name, the second element
    // is filled with an empty string.
    //
    // [$first, $last]:
    // This is PHP array destructuring.
    // It assigns the first array element to $first
    // and the second array element to $last.
    //
    // Both values are then available for insertion
    // into the patients database table.
    [$first, $last] = array_pad(explode(' ', trim($in['full_name']), 2), 2, '');

    // ============================================================
    // 5. DATABASE CONNECTION
    // ============================================================
    //
    // Establishes a connection to the MediLink database.
    //
    // db() is a database helper function provided by the
    // database configuration loaded through auth.php.
    //
    // It returns the database connection object, typically
    // a PDO (PHP Data Objects) instance.
    //
    // The connection is stored in $db so that the following
    // database operations can use the same connection.
    $db = db();

    // ============================================================
    // 6. DATABASE TRANSACTION
    // ============================================================
    //
    // Starts a try block to execute the database operations.
    //
    // If a PDOException occurs during these operations,
    // PHP transfers execution to the catch block.
    //
    // A database transaction is used because patient registration
    // requires two related INSERT operations:
    //
    // 1. Insert the account information into the users table.
    // 2. Insert the patient's personal information into the patients table.
    //
    // Both operations should succeed together.
    // If one operation fails, the transaction can be rolled back
    // to prevent an incomplete registration.
    try {

        // Starts a new database transaction.
        //
        // beginTransaction() tells the database that the following
        // database modifications belong to one transaction.
        //
        // The changes are not permanently committed until commit()
        // is executed successfully.
        $db->beginTransaction();

        // ========================================================
        // 7. INSERT ACCOUNT INFORMATION INTO USERS TABLE
        // ========================================================
        //
        // Prepares an SQL INSERT statement to create a new user account.
        //
        // The users table stores the main authentication information.
        //
        // The columns being inserted are:
        //
        // email:
        // Stores the patient's email address.
        //
        // password_hash:
        // Stores the securely hashed password instead of the
        // original plain-text password.
        //
        // role:
        // Assigns the account the fixed role 'patient'.
        //
        // IMPORTANT:
        // The role is written directly into the SQL statement
        // rather than accepting a role from the registration request.
        // This prevents public users from choosing privileged roles
        // such as admin or doctor through this registration API.
        //
        // The two question marks (?) are SQL parameter placeholders.
        // Their actual values are supplied through execute().
        //
        // prepare() creates the SQL statement before execution.
        $db->prepare("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'patient')")

           // Executes the prepared INSERT statement.
           //
           // execute() supplies the values corresponding to the
           // two question-mark placeholders in the SQL statement.
           //
           // First value:
           // $in['email'] contains the email address submitted
           // by the patient through the registration form.
           //
           // Second value:
           // password_hash() securely converts the submitted password
           // into a password hash before it is stored in the database.
           //
           // PASSWORD_DEFAULT tells PHP to use its currently recommended
           // default password-hashing algorithm.
           //
           // The original plain-text password is not inserted directly
           // into the database.
           //
           // This operation creates the main user account
           // in the users table.
           ->execute([$in['email'], password_hash($in['password'], PASSWORD_DEFAULT)]);

        // ========================================================
        // 8. INSERT PERSONAL INFORMATION INTO PATIENTS TABLE
        // ========================================================
        //
        // Prepares another SQL INSERT statement.
        //
        // The patients table stores patient-specific personal information.
        //
        // The columns being inserted are:
        //
        // user_id:
        // Links this patient record to the corresponding account
        // in the users table.
        //
        // first_name:
        // Stores the first part of the patient's full name.
        //
        // last_name:
        // Stores the remaining part of the patient's full name.
        //
        // date_of_birth:
        // Stores the patient's date of birth.
        //
        // gender:
        // Stores the gender information submitted during registration.
        //
        // email:
        // Stores the patient's email address.
        //
        // The question marks (?) represent parameter placeholders.
        // Their actual values are supplied in the execute() statement.
        $db->prepare('INSERT INTO patients (user_id, first_name, last_name, date_of_birth, gender, email) VALUES (?, ?, ?, ?, ?, ?)')

           // Executes the prepared INSERT statement for the patients table.
           //
           // $db->lastInsertId():
           // Retrieves the ID generated by the previous INSERT operation
           // into the users table.
           //
           // This ID is important because it connects the patient's
           // personal record to the newly created user account.
           //
           // $first:
           // Contains the patient's first name.
           //
           // $last:
           // Contains the patient's last name.
           //
           // $in['date_of_birth']:
           // Contains the submitted date of birth.
           //
           // $in['gender']:
           // Contains the submitted gender information.
           //
           // $in['email']:
           // Contains the submitted email address.
           //
           // The execute() method inserts all six values
           // into their corresponding patients table columns.
           //
           // This establishes the relationship between the users
           // table and the patients table through user_id.
           ->execute([$db->lastInsertId(), $first, $last, $in['date_of_birth'], $in['gender'], $in['email']]);

        // ========================================================
        // 9. COMMIT DATABASE TRANSACTION
        // ========================================================
        //
        // Confirms that both database INSERT operations completed.
        //
        // commit() permanently saves the changes made during
        // the current transaction.
        //
        // This means the new account information in the users table
        // and the personal information in the patients table
        // are committed together.
        //
        // If an error occurs before this point, the catch block
        // can roll back the transaction instead.
        $db->commit();

        // ========================================================
        // 10. SEND SUCCESS RESPONSE
        // ========================================================
        //
        // Sends a successful JSON response back to the frontend.
        //
        // 'status' indicates that the registration was successful.
        //
        // 'message' provides a confirmation that the account
        // has been created and the patient can now sign in.
        //
        // HTTP 201 means Created.
        // It is the appropriate success status for a request
        // that creates a new database resource.
        //
        // json_out() sends the JSON response and stops PHP execution.
        json_out(['status' => 'success', 'message' => 'Account created. You can sign in now.'], 201);

    // ============================================================
    // 11. HANDLE DATABASE ERRORS
    // ============================================================
    //
    // Executes this catch block if a PDOException occurs
    // during the database operations inside the try block.
    //
    // PDOException is an exception type used by PHP's PDO database
    // interface to represent database-related errors.
    //
    // The exception object is stored in $e.
    // This code does not currently use $e to inspect or log
    // the specific database error.
    } catch (PDOException $e) {

        // Checks whether the database connection still has
        // an active transaction.
        //
        // inTransaction() returns true if a transaction is active.
        //
        // If it is active, rollBack() cancels the changes made
        // during that transaction.
        //
        // The && operator means AND.
        // PHP executes rollBack() only if inTransaction() returns true.
        //
        // This prevents a partially completed registration.
        // For example, if the users INSERT succeeds but the patients
        // INSERT fails, the rollback can cancel the earlier insertion
        // instead of leaving an incomplete user account.
        $db->inTransaction() && $db->rollBack();

        // Sends an error response to the frontend.
        //
        // 'status' indicates that registration failed.
        //
        // 'message' informs the user that the submitted email
        // is already registered.
        //
        // HTTP 409 means Conflict.
        // It commonly indicates that the request conflicts
        // with existing database information, such as a unique
        // email address that is already in use.
        //
        // json_out() sends the response and terminates execution.
        json_out(['status' => 'error', 'message' => 'This email is already registered'], 409);
    }

    // Stops further PHP execution after processing the POST request.
    //
    // This prevents the script from continuing into the GET/browser
    // registration-page section after the API request has been handled.
    exit;
}

/* --------------------------------------------------------------- PAGE */

// Sets the response type to HTML and uses UTF-8 character encoding.
// This section is executed when the browser requests the registration page.
header('Content-Type: text/html; charset=utf-8');
?>

<!DOCTYPE html>
<html lang="en">
<head>

<!-- Defines the character encoding used by the page. -->
<meta charset="utf-8">

<!-- Makes the registration page responsive on mobile devices and desktops. -->
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Sets the browser tab title. -->
<title>Create account | Hospital Management</title>

<!-- Establishes early connections to Google Fonts to improve font loading speed. -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Imports the Sora font in different font weights. -->
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600&display=swap" rel="stylesheet">

<style>
  /* Defines reusable colors and font settings for the registration page. */
  :root { --ice:#EAF3F6; --ink:#0B2A3C; --soft:#3E5A6B; --signal:#00A3A1; --deep:#007B7A; --line:#C9DCE3; --alert:#B3312F; --white:#fff;
          --font:"Sora","Segoe UI",system-ui,-apple-system,sans-serif; }

  /* Applies border-box sizing and removes default margins from all elements. */
  * { box-sizing:border-box; margin:0; }

  /* Ensures the HTML document and body occupy at least the full available height. */
  html,body { min-height:100%; }

  /* Defines the general page font, text color, background, and line spacing. */
  body { font-family:var(--font); color:var(--ink); background:var(--ice); line-height:1.6; -webkit-font-smoothing:antialiased; }

  /* Creates the main two-column layout.
     The left section contains branding and information.
     The right section contains the registration form. */
  .shell { min-height:100vh; display:grid; grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr); }

  /* Styles the left information panel with a dark background and grid pattern. */
  .monitor { background:var(--ink); color:#fff; display:flex; flex-direction:column; justify-content:space-between; padding:48px clamp(28px,5vw,72px);
             background-image:linear-gradient(rgba(191,233,234,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(191,233,234,.07) 1px,transparent 1px); background-size:32px 32px; }

  /* Arranges the brand icon and brand name horizontally. */
  .brand { display:flex; align-items:center; gap:12px; font-weight:600; font-size:1.05rem; }

  /* Creates the colored square background for the medical plus icon. */
  .mark { width:34px; height:34px; border-radius:8px; background:var(--signal); display:grid; place-items:center; }

  /* Controls the size of the SVG brand icon. */
  .mark svg { width:20px; height:20px; }

  /* Styles the main promotional heading in the left panel. */
  .pitch h1 { font-size:clamp(1.8rem,3vw,2.6rem); line-height:1.15; font-weight:500; letter-spacing:-.02em; max-width:15ch; }

  /* Removes default list styling and arranges the feature list vertically. */
  .perks { list-style:none; padding:0; margin-top:22px; display:grid; gap:12px; color:#A9C4D0; }

  /* Arranges each feature's icon and text in a horizontal row. */
  .perks li { display:flex; gap:12px; align-items:flex-start; }

  /* Styles the feature icons displayed beside the promotional text. */
  .perks svg { flex:none; width:20px; height:20px; margin-top:2px; color:var(--signal); }

  /* Centers the registration form in the right panel. */
  .panel { display:grid; place-items:center; padding:40px 24px; }

  /* Controls the maximum width of the registration form container. */
  .card { width:100%; max-width:460px; }

  /* Styles the registration form heading. */
  .card h2 { font-size:1.7rem; font-weight:500; letter-spacing:-.01em; }

  /* Styles the short description below the registration heading. */
  .card .sub { color:var(--soft); margin:6px 0 26px; }

  /* Adds spacing between individual form fields. */
  .field { margin-bottom:16px; }

  /* Displays form labels above their respective input fields. */
  .field label { display:block; font-size:.9rem; font-weight:500; margin-bottom:6px; }

  /* Places two related fields in a two-column layout. */
  .row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }

  /* Provides a positioning reference for elements inside an input container. */
  .control { position:relative; }

  /* Applies common styling to text inputs and dropdown fields. */
  .control input,.control select { width:100%; height:50px; padding:0 16px; font:inherit; color:var(--ink); background:var(--white); border:1px solid var(--line); border-radius:12px; appearance:none; transition:border-color .15s,box-shadow .15s; }

  /* Adds a custom dropdown arrow to the gender selection field. */
  .control select { background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%233E5A6B' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 16px center; padding-right:40px; }

  /* Sets the color of placeholder text inside input fields. */
  .control input::placeholder { color:#8BA3AF; }

  /* Highlights an input or dropdown when the user selects it. */
  .control input:focus,.control select:focus { outline:none; border-color:var(--signal); box-shadow:0 0 0 4px rgba(0,163,161,.18); }

  /* Highlights a field when JavaScript marks it as invalid. */
  [aria-invalid="true"] { border-color:var(--alert)!important; }

  /* Positions and styles the Show/Hide password button inside the password field. */
  .toggle { position:absolute; right:6px; top:6px; height:38px; padding:0 12px; border:0; background:transparent; color:var(--deep); font:inherit; font-size:.85rem; font-weight:500; border-radius:8px; cursor:pointer; }

  /* Changes the password toggle background when hovered or focused. */
  .toggle:hover { background:var(--ice); } .toggle:focus-visible { outline:3px solid var(--signal); }

  /* Adds extra right padding so the password text does not overlap the Show/Hide button. */
  .pw input { padding-right:76px; }

  /* Creates the background track for the password strength indicator. */
  .meter { height:5px; border-radius:3px; background:var(--line); margin-top:8px; overflow:hidden; }

  /* Styles the inner bar whose width and color are controlled by JavaScript. */
  .meter i { display:block; height:100%; width:0; background:var(--alert); transition:width .2s,background .2s; }

  /* Defines the appearance of small helper text below a field. */
  .hint { font-size:.8rem; color:var(--soft); margin-top:6px; }

  /* Initially hides the message area used for validation and server responses. */
  .msg { display:none; margin-bottom:16px; padding:12px 14px; border-radius:10px; font-size:.9rem; }

  /* Displays the message area when JavaScript adds the show class. */
  .msg.show { display:block; }

  /* Defines the appearance of error messages. */
  .msg.error { background:#FBECEB; color:var(--alert); border:1px solid #F0C4C3; }

  /* Defines the appearance of successful registration messages. */
  .msg.ok { background:#E3F6F1; color:#0A5A4C; border:1px solid #A9E0D2; }

  /* Styles the Create Account button. */
  .submit { width:100%; height:52px; border:0; border-radius:12px; cursor:pointer; background:var(--signal); color:#fff; font:inherit; font-weight:600; font-size:1rem; transition:background .15s,transform .08s; margin-top:4px; }

  /* Changes the submit button appearance when hovered or clicked. */
  .submit:hover { background:var(--deep); } .submit:active { transform:translateY(1px); }

  /* Adds a visible keyboard-focus outline to the submit button. */
  .submit:focus-visible { outline:3px solid var(--ink); outline-offset:3px; }

  /* Changes the button appearance while registration is being processed. */
  .submit[disabled] { opacity:.7; cursor:progress; }

  /* Styles the alternative sign-in text below the registration form. */
  .alt { margin-top:22px; text-align:center; font-size:.92rem; color:var(--soft); }

  /* Styles the Sign in link and adds an underline when hovered. */
  .alt a { color:var(--deep); font-weight:500; text-decoration:none; } .alt a:hover { text-decoration:underline; }

  /* Responsive layout for screens with a width of 860px or less. */
  @media (max-width:860px) {

    /* Changes the main layout from two columns to one column. */
    .shell { grid-template-columns:1fr; }

    /* Reduces padding in the information panel on smaller screens. */
    .monitor { padding:28px 24px; }

    /* Adjusts the heading size and allows it to use the available width. */
    .pitch h1 { font-size:1.6rem; max-width:none; }

    /* Hides the promotional feature list on smaller screens. */
    .perks { display:none; }

    /* Adjusts the registration panel and stacks paired fields vertically. */
    .panel { align-items:start; padding-top:28px; } .row { grid-template-columns:1fr; gap:0; }
  }
</style>
</head>

<body>

<!-- Main wrapper containing the left information panel and right registration panel. -->
<div class="shell">

  <!-- Left-side branding and promotional information section. -->
  <aside class="monitor">

    <!-- Displays the medical plus icon and application name. -->
    <div class="brand"><span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0B2A3C" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>Hospital Management</div>

    <!-- Displays the main promotional heading and available system features. -->
    <div class="pitch">
      <h1>Your health, in one place.</h1>

      <!-- Lists some features available to patients in the system. -->
      <ul class="perks">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>Book and manage appointments</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>See prescriptions, records and bills</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>Check symptoms and get health reminders</li>
      </ul>
    </div>

    <!-- Empty element used to maintain the flexbox spacing of the left panel. -->
    <div></div>
  </aside>

  <!-- Right-side section containing the patient registration form. -->
  <main class="panel">
    <div class="card">

      <!-- Registration form heading and explanation of available account types. -->
      <h2>Create your account</h2>
      <p class="sub">Patient sign-up. Doctors and staff are added by an administrator.</p>

      <!-- Registration form.
           novalidate disables the browser's default validation popups.
           JavaScript handles the form validation instead. -->
      <form id="form" novalidate>

        <!-- Patient full name input. -->
        <div class="field">
          <label for="full_name">Full name</label>
          <div class="control"><input id="full_name" type="text" autocomplete="name" placeholder="First and last name"></div>
        </div>

        <!-- Patient email address input. -->
        <div class="field">
          <label for="email">Email</label>
          <div class="control"><input id="email" type="email" autocomplete="email" placeholder="name@example.com"></div>
        </div>

        <!-- Groups date of birth and gender into a two-column row. -->
        <div class="row">
          <div class="field">
            <label for="dob">Date of birth</label>

            <!-- The PHP date() function sets today's date as the maximum selectable date. -->
            <div class="control"><input id="dob" type="date" max="<?= date('Y-m-d') ?>"></div>
          </div>

          <div class="field">
            <label for="gender">Gender</label>

            <!-- Provides the available gender selection options. -->
            <div class="control">
              <select id="gender"><option value="">Select</option><option>Male</option><option>Female</option><option>Other</option></select>
            </div>
          </div>
        </div>

        <!-- Password creation field. -->
        <div class="field">
          <label for="password">Password</label>
          <div class="control pw">

            <!-- type="password" hides the characters entered by the user. -->
            <input id="password" type="password" autocomplete="new-password" placeholder="At least 6 characters">

            <!-- Button that allows the user to show or hide the password. -->
            <button type="button" class="toggle" id="toggle" aria-label="Show password" aria-pressed="false">Show</button>
          </div>

          <!-- Visual password strength indicator updated by JavaScript. -->
          <div class="meter" aria-hidden="true"><i id="bar"></i></div>
        </div>

        <!-- Confirmation field to ensure the user enters the same password twice. -->
        <div class="field">
          <label for="confirm">Confirm password</label>
          <div class="control"><input id="confirm" type="password" autocomplete="new-password" placeholder="Type it again"></div>
        </div>

        <!-- Displays validation errors or registration success messages.
             role and aria-live help assistive technologies announce messages. -->
        <div class="msg" id="msg" role="alert" aria-live="assertive"></div>

        <!-- Submits the registration form using JavaScript. -->
        <button class="submit" id="submit" type="submit">Create account</button>
      </form>

      <!-- Provides a link for users who already have an account. -->
      <p class="alt">Already registered? <a href="login.php">Sign in</a></p>
    </div>
  </main>
</div>

// Creates a shortcut function for selecting HTML elements by their ID.
const $ = id => document.getElementById(id);

// Stores references to frequently used HTML elements.
// msg = message area, btn = submit button, pass = password input.
const msg = $('msg'), btn = $('submit'), pass = $('password');

// Function for displaying validation messages and highlighting invalid fields.
function say(text, kind, field) {

    // Displays the supplied message and applies the relevant CSS class.
    // kind can be 'error' or 'ok'.
    msg.textContent = text; msg.className = 'msg show ' + kind;

    // Removes the invalid state from all previously highlighted fields.
    document.querySelectorAll('[aria-invalid]').forEach(x => x.removeAttribute('aria-invalid'));

    // If a field is provided, marks it invalid and moves keyboard focus to it.
    if (field) { field.setAttribute('aria-invalid', 'true'); field.focus(); }
}

// Clears the message area and removes invalid-field highlighting.
function clear() { msg.className = 'msg'; document.querySelectorAll('[aria-invalid]').forEach(x => x.removeAttribute('aria-invalid')); }

// Adds an input event listener to every input and select field.
// Whenever the user edits a field, the previous validation message is cleared.
document.querySelectorAll('input,select').forEach(x => x.addEventListener('input', clear));

// Handles the Show/Hide password button when it is clicked.
$('toggle').addEventListener('click', function () {

    // Checks whether the password is currently hidden.
    const show = pass.type === 'password';

    // Changes both password fields between hidden and visible text.
    pass.type = show ? 'text' : 'password'; $('confirm').type = pass.type;

    // Updates the button text according to the current visibility state.
    this.textContent = show ? 'Hide' : 'Show';

    // Updates accessibility information to indicate whether the password is visible.
    this.setAttribute('aria-pressed', show);
    this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});

// Monitors password input and updates the password strength indicator.
pass.addEventListener('input', () => {

    // Gets the current password value and initializes the strength score.
    const v = pass.value; let s = 0;

    // Adds one point if the password contains at least 6 characters.
    if (v.length >= 6) s++;

    // Adds another point if the password contains at least 10 characters.
    if (v.length >= 10) s++;

    // Adds one point if the password contains both uppercase and lowercase letters.
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;

    // Adds one point if the password contains both a digit and a special character.
    if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) s++;

    // Selects the strength indicator bar.
    const bar = $('bar');

    // Adjusts the bar width based on the strength score.
    // Each strength point represents 25% of the total width.
    bar.style.width = (v ? Math.max(1, s) * 25 : 0) + '%';

    // Changes the bar color based on the calculated strength score.
    // Red = weaker, orange = medium, green = stronger.
    bar.style.background = s <= 1 ? '#B3312F' : s === 2 ? '#C98A1B' : '#0A8F6C';
});

// Handles form submission asynchronously.
$('form').addEventListener('submit', async e => {

    // Prevents the browser from performing its normal form submission/reload.
    e.preventDefault();

    // Clears any previous validation messages.
    clear();

    // Collects all form values into a JavaScript object.
    // trim() removes unnecessary spaces from the full name and email.
    const p = { full_name: $('full_name').value.trim(), email: $('email').value.trim(), password: pass.value, date_of_birth: $('dob').value, gender: $('gender').value };

    // Checks whether the full name has been entered.
    if (!p.full_name) return say('Enter your full name.', 'error', $('full_name'));

    // Checks whether the email address has been entered.
    if (!p.email) return say('Enter your email address.', 'error', $('email'));

    // Checks whether the date of birth has been selected.
    if (!p.date_of_birth) return say('Enter your date of birth.', 'error', $('dob'));

    // Checks whether a gender option has been selected.
    if (!p.gender) return say('Select your gender.', 'error', $('gender'));

    // Checks the minimum password length before sending data to the server.
    if (p.password.length < 6) return say('Password must be at least 6 characters.', 'error', pass);

    // Checks whether the password and confirmation password match.
    if (p.password !== $('confirm').value) return say('The two passwords do not match.', 'error', $('confirm'));

    // Disables the submit button to prevent repeated submissions.
    // Changes the button text to indicate that registration is processing.
    btn.disabled = true; btn.textContent = 'Creating account...';

    try {

      // Sends the registration information to the current PHP endpoint.
      // fetch() makes an HTTP POST request.
      // Content-Type tells the server that the request body contains JSON.
      // credentials: 'same-origin' allows same-origin cookies to be included.
      // JSON.stringify() converts the JavaScript object into JSON text.
      const res = await fetch(location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify(p) });

      // Converts the server response into a JavaScript object.
      // If JSON parsing fails, an empty object is used instead.
      const data = await res.json().catch(() => ({}));

      // Checks whether the HTTP request succeeded and the server returned success.
      if (res.ok && data.status === 'success') {

        // Displays the successful account creation message.
        say((data.message || 'Account created.') + ' Taking you to sign in...', 'ok');

        // Updates the button text to confirm successful registration.
        btn.textContent = 'Account created';

        // Redirects the user to the login page after 1.6 seconds.
        setTimeout(() => location.href = 'login.php', 1600);

        // Stops further execution of the submit handler.
        return;
      }

      // Displays the error message returned by the server.
      // Uses a fallback message if the server does not provide one.
      say(data.message || 'Could not create the account. Try again.', 'error');

    } catch (err) {

      // Handles network errors or situations where the server cannot be reached.
      say('Cannot reach the server. Check your connection and try again.', 'error');
    }

    // Re-enables the submit button after an unsuccessful registration attempt.
    // Restores its original text so the user can try again.
    btn.disabled = false; btn.textContent = 'Create account';
});
