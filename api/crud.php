<?php
// crud.php: one API for all tables, plus a designed records manager.
//   Browser visit (no ?format=json)                 -> the records page
//   GET    crud.php?table=patients[&id=1][&status=Pending]   -> list / single / filtered (JSON)
//   POST   crud.php?table=patients   {json body}             -> create
//   PUT    crud.php?table=patients&id=1   {json body}        -> update
//   DELETE crud.php?table=patients&id=1                      -> delete
//   GET    crud.php?meta=tables                              -> tables this user may open (used by the page)
//   GET    crud.php?table=patients&meta=1                    -> column details (used by the page)
// Lives in: <project>/api/crud.php

// Loads database and authentication/session helper functions.
require_once '../includes/auth.php';

// Page settings: paths from THIS file. Adjust if your folders differ.
$ROOT = '../'; // Relative path to the project root from the api folder.
$LOGIN_PAGE  = 'auth/login.php'; // Login page location.
$LOGOUT_PAGE = 'auth/logout.php'; // Logout page location.

// table => [primary key, has patient_id?, has doctor_id?, roles allowed to change data]
// Defines which database tables this CRUD API supports.
// Each table has its primary key, relationship indicators, and roles allowed to modify it.
$TABLES = [
    'patients'            => ['patient_id',        0, 0, ['admin', 'staff', 'doctor']],
    'doctors'             => ['doctor_id',         0, 0, ['admin', 'staff']],
    'staff'               => ['staff_id',          0, 0, ['admin']],
    'appointments'        => ['appointment_id',    1, 1, ['admin', 'staff', 'doctor', 'patient']],
    'medical_records'     => ['record_id',         1, 1, ['admin', 'doctor']],
    'prescriptions'       => ['prescription_id',   1, 1, ['admin', 'doctor']],
    'investigations'      => ['investigation_id',  1, 1, ['admin', 'doctor', 'datascientist']],
    'billing'             => ['bill_id',           1, 0, ['admin', 'staff', 'financial']],
    'insurance_claims'    => ['claim_id',          1, 0, ['admin', 'staff', 'financial', 'insurance']],
    'symptoms_input'      => ['symptom_id',        1, 0, ['admin', 'doctor', 'datascientist', 'patient']],
    'disease_predictions' => ['prediction_id',     1, 0, ['admin', 'doctor', 'datascientist']],
    'recommendations'     => ['recommendation_id', 1, 0, ['admin', 'doctor', 'datascientist']],
    'health_reminders'    => ['reminder_id',       1, 0, ['admin', 'doctor', 'datascientist', 'patient']],
];

// Checks whether the request is a normal browser page visit.
// It must be a GET request, must not request JSON or metadata,
// and the browser must accept HTML content.
$wantsHtml = $_SERVER['REQUEST_METHOD'] === 'GET'
    && !isset($_GET['format']) && !isset($_GET['meta'])
    && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html');

/* --------------------------------------------------------------- PAGE */
// If the user opens crud.php directly in a browser, display the Records Manager page.
if ($wantsHtml) {
    // Tells the browser that the response contains HTML using UTF-8 encoding.
    header('Content-Type: text/html; charset=utf-8');

    // Gets the currently logged-in user's information from the session.
    $u = $_SESSION['user'] ?? null;

    // If no user is logged in, redirect them to the login page and stop execution.
    if (!$u) { header('Location: ' . $LOGIN_PAGE); exit; }

    // Creates a shortcut function to safely escape values before displaying them in HTML.
    // ENT_QUOTES protects both single and double quotation marks.
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

    // Finds the dashboard page associated with the user's role.
    // If the role does not exist in HOME, it uses the project root.
    $home = isset(HOME[$u['role']]) ? $ROOT . 'dashboards/' . HOME[$u['role']] : $ROOT;

    // Determines which roles are allowed to see the Insights navigation link.
    // The third argument true makes the role comparison strict.
    $canInsights = in_array($u['role'], ['admin', 'doctor', 'staff', 'financial', 'datascientist', 'insurance'], true);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<!-- Makes the page responsive on mobile devices. -->
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Records | Hospital Management</title>

<!-- Establishes early connections to Google Fonts to improve font loading speed. -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Loads the Sora font family used throughout the Records Manager page. -->
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600&display=swap" rel="stylesheet">

<style>
  /* Centralized design variables: colors and font used throughout the page. */
  :root { --ice:#EAF3F6; --ink:#0B2A3C; --soft:#3E5A6B; --signal:#00A3A1; --deep:#007B7A; --line:#C9DCE3; --alert:#B3312F; --ok:#0A7A5C; --font:"Sora","Segoe UI",system-ui,sans-serif; }

  /* Applies border-box sizing and removes default margins from all elements. */
  * { box-sizing:border-box; margin:0; }

  /* Sets the overall page font, background, text color, and line spacing. */
  body { font-family:var(--font); background:var(--ice); color:var(--ink); line-height:1.5; -webkit-font-smoothing:antialiased; }

  /* Top navigation bar: dark background, horizontal alignment, and subtle grid pattern. */
  .top { background:var(--ink); color:#fff; height:60px; padding:0 24px; display:flex; align-items:center; gap:20px;
         background-image:linear-gradient(rgba(191,233,234,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(191,233,234,.07) 1px,transparent 1px); background-size:32px 32px; }

  /* Aligns the brand name and logo horizontally. */
  .brand { display:flex; align-items:center; gap:10px; font-weight:600; }

  /* Styles the small square logo container and its SVG icon. */
  .mark { width:30px; height:30px; border-radius:8px; background:var(--signal); display:grid; place-items:center; } .mark svg { width:18px; height:18px; }

  /* Places navigation links at the right side of the top bar. */
  .top nav { margin-left:auto; display:flex; align-items:center; gap:18px; font-size:.9rem; }

  /* Defines the normal appearance and hover appearance of navigation links. */
  .top a { color:#CFE3EA; text-decoration:none; } .top a:hover,.top a.on { color:#fff; }

  /* Highlights the currently active navigation link with a bottom border. */
  .top a.on { border-bottom:2px solid var(--signal); padding-bottom:3px; }

  /* Styles the logged-in user's name and role in the navigation bar. */
  .who { color:#A9C4D0; font-size:.85rem; }

  /* Main page layout: sidebar on the left and records content on the right. */
  .layout { display:grid; grid-template-columns:230px minmax(0,1fr); gap:24px; max-width:1400px; margin:0 auto; padding:26px 24px 60px; align-items:start; }

  /* Sidebar container for the list of database tables. */
  .side { background:#fff; border:1px solid var(--line); border-radius:14px; padding:10px; position:sticky; top:16px; }

  /* Styles the sidebar heading. */
  .side h2 { font-size:.8rem; font-weight:500; color:var(--soft); padding:8px 10px 6px; }

  /* Styles each table-selection button in the sidebar. */
  .side button { display:block; width:100%; text-align:left; border:0; background:transparent; font:inherit; font-size:.92rem; color:var(--ink); padding:9px 12px; border-radius:9px; cursor:pointer; }

  /* Changes the table button background when the mouse hovers over it. */
  .side button:hover { background:var(--ice); }

  /* Highlights the currently selected table using aria-current. */
  .side button[aria-current="true"] { background:var(--ink); color:#fff; }

  /* Adds a visible outline when a sidebar button receives keyboard focus. */
  .side button:focus-visible { outline:3px solid var(--signal); outline-offset:1px; }

  /* Aligns the page title, record count, search box, and New Record button. */
  .bar { display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:16px; }

  /* Styles the main heading of the currently selected table. */
  .bar h1 { font-size:1.6rem; font-weight:500; letter-spacing:-.015em; margin-right:auto; }

  /* Styles the number of records currently displayed. */
  .count { font-size:.85rem; color:var(--soft); }

  /* Search input styling. */
  .search { height:42px; width:240px; padding:0 14px; font:inherit; border:1px solid var(--line); border-radius:10px; background:#fff; color:var(--ink); }

  /* Adds a teal border and focus shadow to search and form inputs. */
  .search:focus,.in:focus { outline:none; border-color:var(--signal); box-shadow:0 0 0 4px rgba(0,163,161,.18); }

  /* Main button styling, including size, background, text, and cursor. */
  .btn { height:42px; padding:0 18px; border:0; border-radius:10px; background:var(--signal); color:#fff; font:inherit; font-weight:600; font-size:.92rem; cursor:pointer; }

  /* Changes the main button background on hover and adds keyboard focus styling. */
  .btn:hover { background:var(--deep); } .btn:focus-visible { outline:3px solid var(--ink); outline-offset:2px; }

  /* Secondary button style, used for actions such as Cancel. */
  .btn.ghost { background:#fff; color:var(--ink); border:1px solid var(--line); font-weight:500; } .btn.ghost:hover { border-color:var(--signal); background:#fff; }

  /* Red button style for destructive actions such as Delete. */
  .btn.danger { background:var(--alert); } .btn.danger:hover { background:#8E2523; }

  /* Makes disabled buttons look inactive and changes the cursor to indicate processing. */
  .btn[disabled] { opacity:.7; cursor:progress; }

  /* Scrollable container for the database records table. */
  .tablewrap { background:#fff; border:1px solid var(--line); border-radius:14px; overflow:auto; max-height:calc(100vh - 210px); }

  /* Sets the table to occupy the full available width with collapsed borders. */
  table { border-collapse:collapse; width:100%; font-size:.88rem; }

  /* Styles table headings and keeps them visible while scrolling vertically. */
  th { position:sticky; top:0; background:#F4F9FB; text-align:left; font-weight:600; font-size:.8rem; color:var(--soft); padding:12px 14px; border-bottom:1px solid var(--line); white-space:nowrap; }

  /* Styles each data cell and truncates long text with an ellipsis. */
  td { padding:11px 14px; border-bottom:1px solid #E6EFF3; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

  /* Adds a subtle background to a row when the mouse hovers over it. */
  tr:hover td { background:#F8FCFD; }

  /* Uses a lighter text color for empty or NULL values. */
  td.null { color:#9BB1BC; }

  /* Keeps action buttons aligned to the right and visible while horizontally scrolling. */
  td.act { white-space:nowrap; text-align:right; position:sticky; right:0; background:#fff; }

  /* Styles Edit and Delete buttons inside the action column. */
  td.act button { border:1px solid var(--line); background:#fff; font:inherit; font-size:.8rem; padding:5px 11px; border-radius:8px; cursor:pointer; margin-left:6px; }

  /* Hover styles for Edit and Delete buttons. */
  td.act button:hover { border-color:var(--signal); } td.act button.del:hover { border-color:var(--alert); color:var(--alert); }

  /* Loading, empty, and error message area inside the table container. */
  .state { padding:50px 20px; text-align:center; color:var(--soft); }

  /* Styles the HTML dialog used for adding or editing records. */
  dialog { border:0; border-radius:16px; padding:0; width:min(640px,94vw); box-shadow:0 20px 60px rgba(11,42,60,.3); color:var(--ink); font-family:var(--font); }

  /* Darkens the background behind an open dialog. */
  dialog::backdrop { background:rgba(11,42,60,.55); }

  /* Dialog heading area and its title. */
  .dh { padding:20px 24px 4px; } .dh h3 { font-size:1.25rem; font-weight:500; }

  /* Dialog body: two-column form layout with scrolling when content is long. */
  .db { padding:12px 24px; max-height:60vh; overflow:auto; display:grid; grid-template-columns:1fr 1fr; gap:14px; }

  /* Makes a form field span both columns of the dialog grid. */
  .db .full { grid-column:1/-1; }

  /* Styles labels above the form inputs. */
  .db label { display:block; font-size:.85rem; font-weight:500; margin-bottom:5px; }

  /* Highlights the required-field asterisk in red. */
  .db label b { color:var(--alert); font-weight:500; }

  /* Common style for inputs and dropdown fields inside the dialog. */
  .in { width:100%; height:44px; padding:0 12px; font:inherit; font-size:.92rem; color:var(--ink); background:#fff; border:1px solid var(--line); border-radius:10px; }

  /* Gives text areas extra height and allows vertical resizing. */
  textarea.in { height:90px; padding:10px 12px; resize:vertical; }

  /* Aligns the Cancel and Save buttons at the bottom-right of the dialog. */
  .df { padding:14px 24px 22px; display:flex; justify-content:flex-end; gap:10px; }

  /* Error message area inside the add/edit dialog; hidden by default. */
  .dmsg { margin:0 24px; padding:10px 12px; border-radius:10px; background:#FBECEB; color:var(--alert); border:1px solid #F0C4C3; font-size:.88rem; display:none; }

  /* Displays the error message when JavaScript adds the show class. */
  .dmsg.show { display:block; }

  /* Toast notification positioned at the bottom center of the browser window. */
  .toast { position:fixed; left:50%; bottom:28px; transform:translateX(-50%) translateY(20px); background:var(--ink); color:#fff; padding:12px 20px; border-radius:12px; font-size:.9rem; opacity:0; pointer-events:none; transition:opacity .2s,transform .2s; z-index:10; }

  /* Makes the toast visible and moves it into position; error toasts use red. */
  .toast.show { opacity:1; transform:translateX(-50%); } .toast.err { background:var(--alert); }

  /* Responsive layout for tablets and smaller screens. */
  @media (max-width:860px) {
    .layout { grid-template-columns:1fr; } .side { position:static; display:flex; overflow-x:auto; gap:4px; padding:8px; } .side h2 { display:none; }
    .side button { white-space:nowrap; width:auto; } .who { display:none; } .search { width:100%; } .db { grid-template-columns:1fr; }
  }

  /* Removes toast animation for users who prefer reduced motion. */
  @media (prefers-reduced-motion:reduce) { .toast { transition:none; } }
</style>
</head><body>
<!-- Top navigation bar containing the application name and navigation links. -->
<header class="top">
  <!-- Application logo and name. -->
  <div class="brand"><span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0B2A3C" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>Hospital Management</div>
  <nav>
    <!-- Displays the logged-in user's name and role safely. -->
    <span class="who"><?= $e($u['name'] ?? '') ?> · <?= $e(ucfirst($u['role'])) ?></span>

    <!-- Takes the user to their role-specific dashboard. -->
    <a href="<?= $e($home) ?>">Dashboard</a>

    <!-- Marks the Records page as the currently active page. -->
    <a href="crud.php" class="on">Records</a>

    <!-- Displays the Insights link only if the user's role is allowed. -->
    <?php if ($canInsights): ?><a href="stats.php">Insights</a><?php endif; ?>

    <!-- Logs the user out through the authentication endpoint. -->
    <a href="<?= $e($LOGOUT_PAGE) ?>">Sign out</a>
  </nav>
</header>

<!-- Main content area: table navigation sidebar and selected table records. -->
<div class="layout">
  <!-- Sidebar where JavaScript dynamically creates the available table buttons. -->
  <nav class="side" aria-label="Tables"><h2>Tables</h2><div id="tables"></div></nav>
  <section>
    <!-- Toolbar containing the selected table title, record count, search, and add button. -->
    <div class="bar">
      <h1 id="title">Records</h1>
      <span class="count" id="count"></span>

      <!-- Search input used to filter the currently loaded table records. -->
      <input class="search" id="q" type="search" placeholder="Search this table" aria-label="Search this table">

      <!-- JavaScript shows this button only when the current user can write to the table. -->
      <button class="btn" id="add" hidden>New record</button>
    </div>

    <!-- JavaScript inserts the selected database table into this container. -->
    <div class="tablewrap" id="wrap"><div class="state">Loading...</div></div>
  </section>
</div>

<!-- Dialog used for both creating a new record and editing an existing record. -->
<dialog id="form"><form method="dialog" id="f" novalidate>
  <div class="dh"><h3 id="ft">New record</h3></div>

  <!-- JavaScript dynamically generates the form fields based on database column metadata. -->
  <div class="db" id="fields"></div>

  <!-- Displays validation or server error messages inside the form dialog. -->
  <div class="dmsg" id="fmsg" role="alert"></div>

  <!-- Dialog actions: cancel closes the dialog; save submits the form. -->
  <div class="df"><button type="button" class="btn ghost" id="fc">Cancel</button><button type="submit" class="btn" id="fs">Save</button></div>
</form></dialog>

<!-- Separate confirmation dialog shown before permanently deleting a record. -->
<dialog id="confirm"><div class="dh"><h3>Delete this record?</h3></div>
  <div class="db"><p class="full" style="color:var(--soft)">This cannot be undone.</p></div>
  <div class="df"><button type="button" class="btn ghost" id="cn">Keep it</button><button type="button" class="btn danger" id="cy">Delete</button></div>
</dialog>

<!-- Toast notification area used to display success and error messages. -->
<div class="toast" id="toast" role="status"></div>

<script>
  // Shortcut function: retrieves an HTML element using its ID.
  const $ = id => document.getElementById(id);

  // Gets the current page URL path; this same endpoint is used for API requests.
  const API = location.pathname;

  // These database columns are hidden from the records table and generated forms.
  // Password hashes must not be displayed in the Records Manager.
  const HIDE = ['created_at', 'updated_at', 'password_hash'];

  // Application state variables:
  // tables = available tables; cur = selected table; meta = column information;
  // rows = loaded records; canWrite = permission to modify records;
  // editRow = record currently being edited; role = logged-in user's role.
  let tables = [], cur = null, meta = null, rows = [], canWrite = false, editRow = null, role = '';

  // Converts database column names into readable labels.
  // Example: patient_id becomes Patient id.
  const human = s => s.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());

  // Creates an HTML element dynamically.
  // tag = element type, cls = CSS class, text = optional text content.
  function el(tag, cls, text) { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }

  // Central function for communicating with the PHP CRUD API.
  async function api(qs, opts = {}) {
    // Sends a request to the current API endpoint.
    // credentials: 'same-origin' includes the session cookie for authentication.
    // If a request has a body, it sends the data as JSON.
    const res = await fetch(API + qs, { credentials: 'same-origin', ...opts, headers: opts.body ? { 'Content-Type': 'application/json' } : {} });

    // Converts the server response into JSON.
    // If JSON parsing fails, uses an empty object instead of throwing immediately.
    const data = await res.json().catch(() => ({}));

    // Checks both the HTTP response and the API's status field.
    // If either indicates failure, throws an error with the server message.
    if (!res.ok || data.status !== 'success') throw new Error(data.message || 'Request failed');

    // Returns the successfully parsed API response.
    return data;
  }

  // Stores the timeout identifier used by the toast notification.
  let tt;

  // Displays a temporary notification message.
  // bad = true displays the error style; otherwise, the normal style is used.
  function toast(text, bad) { const t = $('toast'); t.textContent = text; t.className = 'toast show' + (bad ? ' err' : ''); clearTimeout(tt); tt = setTimeout(() => t.className = 'toast', 2800); }

  // Creates the sidebar buttons for all tables the current user can access.
  function renderTables() {
    // Gets the sidebar container and removes its existing buttons.
    const box = $('tables'); box.replaceChildren();

    // Loops through the available table information received from the API.
    tables.forEach(t => {
      // Creates a button displaying the table's readable label.
      const b = el('button', '', t.label); b.type = 'button';

      // Marks the selected table as current for accessibility and styling.
      b.setAttribute('aria-current', t.name === cur);

      // When clicked, opens the selected table.
      b.onclick = () => open(t.name);

      // Adds the button to the sidebar.
      box.appendChild(b);
    });
  }

  // Loads and displays a selected database table.
  async function open(name) {
    // Updates the selected table and clears the previous search text.
    cur = name; $('q').value = ''; renderTables();

    // Finds the table's display label from the available table list.
    const t = tables.find(x => x.name === name);

    // Updates the page heading using the table label or a generated readable name.
    $('title').textContent = t ? t.label : human(name);

    // Displays a loading message while the API requests are running.
    $('wrap').replaceChildren(el('div', 'state', 'Loading...'));

    // Updates the browser URL without reloading the page.
    // This allows the selected table to be represented in the URL.
    history.replaceState(null, '', '?table=' + encodeURIComponent(name));

    try {
      // Requests column metadata and table records at the same time.
      // Promise.all waits until both API requests have completed.
      const [m, d] = await Promise.all([api('?table=' + name + '&meta=1'), api('?table=' + name)]);

      // Stores the column metadata and returned records.
      meta = m; rows = d.data;

      // Converts the server's can_write permission into a Boolean value.
      canWrite = !!m.can_write;

      // Shows the New record button only if the user has write permission.
      $('add').hidden = !canWrite;

      // Builds and displays the records table.
      drawTable();
    } catch (err) {
      // Displays the error message if either API request fails.
      $('wrap').replaceChildren(el('div', 'state', err.message));

      // Clears the record count and hides the add button after an error.
      $('count').textContent = ''; $('add').hidden = true;
    }
  }

  // Builds the HTML table using the currently loaded records.
  function drawTable() {
    // Reads the search text, removes extra spaces, and converts it to lowercase.
    const q = $('q').value.trim().toLowerCase();

    // If a search term exists, filters records by checking all their values.
    // Otherwise, displays all loaded records.
    const list = q ? rows.filter(r => Object.values(r).join(' ').toLowerCase().includes(q)) : rows;

    // Updates the record count and handles singular/plural wording.
    $('count').textContent = list.length + (list.length === 1 ? ' record' : ' records');

    // Gets column names from the first record.
    // If there are no records, it uses the column names supplied by metadata.
    // The HIDE list removes internal or sensitive columns from display.
    const keys = (rows[0] ? Object.keys(rows[0]) : meta.columns.map(c => c.name)).filter(k => !HIDE.includes(k));

    // If no records match, displays an appropriate empty-state message.
    if (!list.length) { $('wrap').replaceChildren(el('div', 'state', rows.length ? 'Nothing matches your search.' : 'No records yet.' + (canWrite ? ' Use "New record" to add the first one.' : ''))); return; }

    // Creates the table element and its first header row.
    const table = el('table'), head = el('tr');

    // Creates one heading cell for each visible database column.
    keys.forEach(k => head.appendChild(el('th', '', human(k))));

    // Adds an empty heading cell for the Edit/Delete action column when permitted.
    if (canWrite) head.appendChild(el('th', ''));

    // Places the header row inside a thead element and attaches it to the table.
    const thead = el('thead'); thead.appendChild(head); table.appendChild(thead);

    // Creates the table body that will contain the database records.
    const body = el('tbody');

    // Displays a maximum of 300 records in one rendering operation.
    list.slice(0, 300).forEach(r => {
      // Creates a new table row for the current record.
      const tr = el('tr');

      // Creates one table cell for each visible column.
      keys.forEach(k => {
        // Gets the current record's value for this column.
        const v = r[k];

        // Displays an em dash for NULL or empty values.
        // Otherwise, converts the value into text for display.
        const td = el('td', v === null || v === '' ? 'null' : '', v === null || v === '' ? '—' : String(v));

        // Adds the full value as a tooltip when the value is truthy.
        if (v) td.title = String(v);

        // Adds the cell to the current table row.
        tr.appendChild(td);
      });

      // Adds Edit and Delete buttons only when the user has write permission.
      if (canWrite) {
        // Creates the action cell and its two buttons.
        const td = el('td', 'act'), ed = el('button', '', 'Edit'), dl = el('button', 'del', 'Delete');

        // Prevents the buttons from behaving like form submit buttons.
        ed.type = dl.type = 'button';

        // Opens the form with the current record when Edit is clicked.
        ed.onclick = () => form(r);

        // Opens the delete confirmation dialog when Delete is clicked.
        dl.onclick = () => ask(r);

        // Adds both action buttons to the action cell.
        td.append(ed, dl); tr.appendChild(td);
      }

      // Adds the completed record row to the table body.
      body.appendChild(tr);
    });

    // Attaches the completed table body to the table.
    table.appendChild(body);

    // Replaces the loading or previous content with the newly generated table.
    const wrap = $('wrap'); wrap.replaceChildren(table);

    // Displays a notice if more than 300 records matched the search.
    if (list.length > 300) wrap.appendChild(el('div', 'state', 'Showing the first 300 records. Use search to narrow down.'));
  }

  // Re-renders the table whenever the user types in the search input.
  // The meta check ensures that table metadata has already been loaded.
  $('q').addEventListener('input', () => meta && drawTable());  /* ---- create / edit form ---- */
  // Creates the correct HTML input element based on a database column's metadata.
  // c contains column information; value contains the existing value during editing.
  function field(c, value) {
    let inp;

    // If the column contains long text, create a textarea.
    if (c.kind === 'textarea') { inp = el('textarea', 'in'); inp.value = value ?? ''; }

    // If the column is an enum or Boolean, create a dropdown list.
    else if (c.kind === 'enum' || c.kind === 'bool') {
      inp = el('select', 'in');

      // Boolean fields receive No/Yes options.
      // Enum fields receive the allowed options returned by the database metadata.
      const opts = c.kind === 'bool' ? [['0', 'No'], ['1', 'Yes']] : c.options.map(o => [o, o]);

      // Adds a Select option when the field is optional or has no existing value.
      if (!c.required || value == null) inp.appendChild(new Option('Select', ''));

      // Adds each available option to the dropdown.
      opts.forEach(([v, l]) => inp.appendChild(new Option(l, v)));

      // Selects the existing value when editing; otherwise leaves it empty.
      inp.value = value == null ? '' : String(value);
    } else {
      // For other column types, creates a normal input element.
      inp = el('input', 'in');

      // Chooses the HTML input type based on the column's database type.
      // Email-like column names are also detected and use the email input type.
      inp.type = { number: 'number', decimal: 'number', date: 'date', datetime: 'datetime-local', time: 'time' }[c.kind] || (/email/.test(c.name) ? 'email' : 'text');

      // Allows decimal values instead of restricting the input to whole numbers.
      if (c.kind === 'decimal') inp.step = 'any';

      // Sets the input value.
      // For datetime values, converts the database format into the format required by datetime-local.
      inp.value = value == null ? '' : (c.kind === 'datetime' ? String(value).replace(' ', 'T').slice(0, 16) : String(value));
    }

    // Assigns the database column name to the input's name attribute.
    // The ID is used later to retrieve this input with the $() helper.
    inp.name = c.name; inp.id = 'f_' + c.name;

    // Returns the generated input element to the calling function.
    return inp;
  }

  // Opens the record form for creating a new record or editing an existing one.
  function form(row) {
    // Stores the selected record.
    // If row is null, the form is being used to create a new record.
    editRow = row || null;

    // Hides any previous form error message.
    $('fmsg').className = 'dmsg';

    // Updates the dialog title depending on whether the user is adding or editing.
    $('ft').textContent = (row ? 'Edit ' : 'New ') + ($('title').textContent.toLowerCase());

    // Gets the form-fields container and clears its previous fields.
    const box = $('fields'); box.replaceChildren();

    // Loops through the database columns and excludes:
    // auto-generated columns, the primary key, hidden columns,
    // and patient_id when the logged-in user is a patient.
    meta.columns.filter(c => !c.auto && c.name !== meta.pk && !HIDE.includes(c.name) && !(role === 'patient' && c.name === 'patient_id')).forEach(c => {
      // Creates a wrapper for the field.
      // Textareas use the full width of the dialog.
      const w = el('div', c.kind === 'textarea' ? 'full' : ''), l = el('label', '', human(c.name)); l.htmlFor = 'f_' + c.name;

      // Adds a red asterisk beside required field labels.
      if (c.required) { const s = el('b', '', ' *'); l.appendChild(s); }

      // Adds the label and the correctly generated input to the wrapper.
      // Existing values are inserted when editing; new records start with empty values.
      w.append(l, field(c, row ? row[c.name] : null)); box.appendChild(w);
    });

    // Opens the HTML dialog as a modal window.
    $('form').showModal();
  }

  // Opens the form in new-record mode when the New record button is clicked.
  $('add').onclick = () => form(null);

  // Closes the add/edit dialog when Cancel is clicked.
  $('fc').onclick = () => $('form').close();

  // Handles form submission for both creating and updating records.
  $('f').addEventListener('submit', async ev => {
    // Prevents the browser's default form submission and page reload.
    ev.preventDefault();

    // Creates an empty JavaScript object to hold the form data.
    const data = {};

    // Loops through all database columns to collect values from generated inputs.
    meta.columns.forEach(c => {
      // Finds the input corresponding to the current database column.
      // If no input exists, skips that column.
      const i = $('f_' + c.name); if (!i) return;

      // Reads the current value entered by the user.
      let v = i.value;

      // Converts datetime-local format into a database-compatible datetime string.
      // Adds seconds when the input contains only date and hour/minute.
      if (c.kind === 'datetime' && v) v = v.replace('T', ' ') + (v.length === 16 ? ':00' : '');

      // Stores the value using the database column name as the object key.
      data[c.name] = v;
    });

    // Searches for the first required field that has an input but no value.
    const missing = meta.columns.find(c => c.required && $('f_' + c.name) && $('f_' + c.name).value === '');

    // If a required field is empty, displays an error and focuses that input.
    if (missing) { $('fmsg').textContent = human(missing.name) + ' is required.'; $('fmsg').className = 'dmsg show'; $('f_' + missing.name).focus(); return; }

    // Disables the Save button to prevent repeated submissions.
    // Changes its label to show that the request is being processed.
    const btn = $('fs'); btn.disabled = true; btn.textContent = 'Saving...';

    try {
      // If editRow exists, sends a PUT request to update the selected record.
      // The record's primary key is included in the URL.
      if (editRow) await api('?table=' + cur + '&id=' + encodeURIComponent(editRow[meta.pk]), { method: 'PUT', body: JSON.stringify(data) });

      // Otherwise, sends a POST request to create a new record.
      else await api('?table=' + cur, { method: 'POST', body: JSON.stringify(data) });

      // Closes the dialog after a successful request.
      $('form').close();

      // Displays a message depending on whether a record was added or edited.
      toast(editRow ? 'Changes saved' : 'Record added');

      // Reloads the selected table to show the latest database records.
      open(cur);
    } catch (err) {
      // Displays the API error inside the form dialog if the request fails.
      $('fmsg').textContent = err.message; $('fmsg').className = 'dmsg show';
    }

    // Re-enables the Save button and restores its original label.
    btn.disabled = false; btn.textContent = 'Save';
  });

  /* ---- delete ---- */
  // Stores the record that the user has selected for deletion.
  let toDelete = null;

  // Opens the confirmation dialog and remembers the selected record.
  function ask(r) { toDelete = r; $('confirm').showModal(); }

  // Closes the confirmation dialog when the user chooses to keep the record.
  $('cn').onclick = () => $('confirm').close();

  // Runs when the user confirms the deletion.
  $('cy').onclick = async () => {
    try {
      // Sends a DELETE request containing the selected record's primary key.
      await api('?table=' + cur + '&id=' + encodeURIComponent(toDelete[meta.pk]), { method: 'DELETE' });

      // Closes the confirmation dialog after successful deletion.
      $('confirm').close();

      // Displays a success notification.
      toast('Record deleted');

      // Reloads the selected table so the deleted record disappears from the page.
      open(cur);
    }
    catch (err) {
      // Closes the dialog and displays an error notification if deletion fails.
      $('confirm').close(); toast(err.message, true);
    }
  };

  // Immediately runs the initialization function when the page script loads.
  // The async function allows it to wait for the API response.
  (async function init() {
    try {
      // Requests the list of tables available to the logged-in user.
      const d = await api('?meta=tables');

      // Saves the available table information and the user's role.
      tables = d.tables; role = d.role;

      // If the user has no accessible tables, displays an appropriate message and stops.
      if (!tables.length) { $('wrap').replaceChildren(el('div', 'state', 'No tables are available for your role.')); return; }

      // Checks whether a table name was provided in the current URL.
      const wanted = new URLSearchParams(location.search).get('table');

      // Opens the requested table if the user has permission to access it.
      // Otherwise, opens the first available table.
      open(tables.some(t => t.name === wanted) ? wanted : tables[0].name);
    } catch (err) {
      // Displays an error if the initial table-list request fails.
      $('wrap').replaceChildren(el('div', 'state', err.message));
    }
  })();
</script>
</body>
</html>
<?php
    // Stops PHP execution after the HTML Records Manager page has been generated.
    exit;
}/* ---------------------------------------------------------------- API */
// This section runs when the request is an API request rather than a browser page visit.

// Checks whether the user is logged in.
// If not, require_api_login() returns an HTTP 401 JSON response.
$user = require_api_login();

// Gets the PDO database connection using the db() helper function.
$db = db();

// Which tables can this person open? (used by the page's sidebar)
if (($_GET['meta'] ?? '') === 'tables') {

    // Creates an empty array to store the tables accessible to this user.
    $list = [];

    // Loops through the configured tables.
    // Each entry provides the primary key, patient relationship,
    // doctor relationship, and roles allowed to modify the table.
    foreach ($TABLES as $name => [$pk, $hasPatient, $hasDoctor, $writeRoles]) {

        // Determines whether the current user can read this table.
        // Patients can access the patients table, tables containing patient_id,
        // and the doctors table.
        $readable = $user['role'] !== 'patient' || $name === 'patients' || $hasPatient || $name === 'doctors';

        // Adds readable tables to the response.
        // can_write indicates whether the user's role is allowed to modify the table.
        if ($readable) $list[] = ['name' => $name, 'label' => ucfirst(str_replace('_', ' ', $name)), 'can_write' => in_array($user['role'], $writeRoles)];
    }

    // Returns the available tables and the current user's role as JSON.
    json_out(['status' => 'success', 'role' => $user['role'], 'tables' => $list]);
}

// Gets the requested table name from the URL.
// If no table parameter exists, an empty string is used.
$table = $_GET['table'] ?? '';

// Checks whether the requested table exists in the allowed TABLES configuration.
// If not, returns HTTP 404 and stops execution.
if (!isset($TABLES[$table])) json_out(['status' => 'error', 'message' => 'Unknown table'], 404);

// Extracts the table configuration into separate variables.
// $pk = primary key; $hasPatient = patient relationship;
// $hasDoctor = doctor relationship; $writeRoles = allowed modification roles.
[$pk, $hasPatient, $hasDoctor, $writeRoles] = $TABLES[$table];

// Gets the HTTP request method, such as GET, POST, PUT, or DELETE.
$method = $_SERVER['REQUEST_METHOD'];

// Gets the optional record ID from the URL.
$id     = $_GET['id'] ?? null;

// Determines whether this table has a patient_id relationship.
// The patients table itself is also treated as patient-related.
$ownKey = ($table === 'patients' || $hasPatient) ? 'patient_id' : null;

// Determines whether the logged-in user is a patient and the table is patient-related.
// This is used to restrict patients to their own records.
$isOwn  = $user['role'] === 'patient' && $ownKey;   // patients only see their own rows

// Checks whether the current user is allowed to modify this table.
// GET is excluded because it is a read operation.
// POST, PUT, and DELETE require the user's role to appear in writeRoles.
if ($method !== 'GET' && !in_array($user['role'], $writeRoles)) {
    json_out(['status' => 'error', 'message' => 'You cannot change this data'], 403);
}

// Patients may only read the doctor list (needed to book an appointment), nothing else outside their own data.
// If a patient requests a table that is not patient-related and is not doctors,
// the API rejects the request with HTTP 403.
if ($user['role'] === 'patient' && !$ownKey && $table !== 'doctors') json_out(['status' => 'error', 'message' => 'Not allowed'], 403);

// Retrieves the column definitions of the requested database table.
// SHOW COLUMNS returns information such as field name, type, nullability, and default value.
$colRows = $db->query("SHOW COLUMNS FROM `$table`")->fetchAll();

// Extracts only the column names from the database column information.
$cols = array_column($colRows, 'Field');

// Column details so the page can build a proper form.
// This endpoint returns metadata rather than actual records.
if (isset($_GET['meta'])) {

    // Processes every database column to determine its input type and validation requirements.
    $columns = array_map(function ($c) {

        // Converts the database column type to lowercase for easier comparison.
        $type = strtolower($c['Type']);

        // Checks whether the column is automatically generated by the database.
        $auto = stripos($c['Extra'], 'auto_increment') !== false;

        // Default input type is text.
        // Options is used for enum values and remains null for other types.
        $kind = 'text'; $options = null;

        // Identifies a Boolean column represented by tinyint(1).
        if ($type === 'tinyint(1)')                                        $kind = 'bool';

        // Identifies integer database columns.
        elseif (preg_match('/^(tiny|small|medium|big)?int/', $type))       $kind = 'number';

        // Identifies decimal and floating-point database columns.
        elseif (preg_match('/^(decimal|numeric|float|double)/', $type))    $kind = 'decimal';

        // Identifies datetime and timestamp columns.
        elseif (str_starts_with($type, 'datetime') || str_starts_with($type, 'timestamp')) $kind = 'datetime';

        // Identifies date-only columns.
        elseif ($type === 'date')                                          $kind = 'date';

        // Identifies time columns.
        elseif (str_starts_with($type, 'time'))                            $kind = 'time';

        // Identifies text-based database columns and uses a textarea for them.
        elseif (str_contains($type, 'text'))                               $kind = 'textarea';

        // Identifies ENUM columns and extracts their allowed values.
        elseif (str_starts_with($type, 'enum(')) {
            $kind = 'enum';

            // Extracts the individual values inside the database ENUM definition.
            preg_match_all("/'((?:[^']|'')*)'/", $c['Type'], $m);

            // Converts doubled single quotes back into normal single quotes.
            $options = array_map(fn($s) => str_replace("''", "'", $s), $m[1]);
        }

        // Returns the metadata for this column.
        // required is true when NULL is not allowed, there is no default value,
        // and the column is not automatically generated.
        return ['name' => $c['Field'], 'kind' => $kind, 'options' => $options, 'auto' => $auto,
                'required' => $c['Null'] === 'NO' && $c['Default'] === null && !$auto];

    // Processes all database column definitions.
    }, $colRows);

    // Sends the primary key, column metadata, and write permission to the frontend.
    // JavaScript uses this information to generate the add/edit form.
    json_out(['status' => 'success', 'pk' => $pk, 'columns' => $columns, 'can_write' => in_array($user['role'], $writeRoles)]);
}

try {

    // ---------------------------- READ OPERATION ----------------------------
    // Handles GET requests to retrieve records from the selected table.
    if ($method === 'GET') {

        // Selects all columns from the main table using the alias t.
        $select = 't.*';

        // Stores any required SQL JOIN statements.
        $join = '';

        // If the table has first_name, adds a combined full_name field to the results.
        if (in_array('first_name', $cols))    $select .= ", CONCAT(t.first_name, ' ', t.last_name) AS full_name";

        // If the table has date_of_birth, calculates the person's current age.
        if (in_array('date_of_birth', $cols)) $select .= ', TIMESTAMPDIFF(YEAR, t.date_of_birth, CURDATE()) AS age';

        // If the table is related to patients, joins the patients table
        // and includes the patient's full name in the result.
        if ($hasPatient) { $select .= ", CONCAT(p.first_name, ' ', p.last_name) AS patient_name"; $join .= ' LEFT JOIN patients p ON p.patient_id = t.patient_id'; }

        // If the table is related to doctors, joins the doctors table
        // and includes the doctor's full name in the result.
        if ($hasDoctor)  { $select .= ", CONCAT(d.first_name, ' ', d.last_name) AS doctor_name";  $join .= ' LEFT JOIN doctors d ON d.doctor_id = t.doctor_id'; }

        // Filters: id, plus any real column given in the URL (?status=Paid)
        // Starts with 1=1 so additional AND conditions can be appended easily.
        $where = ['1=1'];

        // Stores the values that will be passed to the prepared SQL statement.
        $args = [];

        // If an ID was supplied, adds a primary-key filter.
        // The question mark is a parameter placeholder.
        if ($id !== null) { $where[] = "t.$pk = ?"; $args[] = $id; }

        // Checks all URL query parameters.
        // If a parameter matches a real database column (and is not the primary key),
        // it is added as an additional filter.
        foreach ($_GET as $key => $value) {
            if (in_array($key, $cols) && $key !== $pk) { $where[] = "t.`$key` = ?"; $args[] = $value; }
        }

        // If the logged-in user is a patient, restricts results to that patient's own patient_id.
        if ($isOwn) { $where[] = "t.$ownKey = ?"; $args[] = $user['patient_id']; }

        // Builds the SELECT query.
        // Results are sorted by the primary key in descending order.
        // Prepared parameters are used for filter values.
        $stmt = $db->prepare("SELECT $select FROM `$table` t $join WHERE " . implode(' AND ', $where) . " ORDER BY t.$pk DESC");

        // Executes the query using the collected parameter values.
        $stmt->execute($args);

        // Retrieves all matching records as an array.
        $rows = $stmt->fetchAll();

        // If an ID was requested, returns only the first matching record.
        if ($id !== null) {
            // Returns the record if found; otherwise returns HTTP 404.
            $rows ? json_out(['status' => 'success', 'data' => $rows[0]]) : json_out(['status' => 'error', 'message' => 'Not found'], 404);
        }

        // Returns the full record list and the total number of matching records.
        json_out(['status' => 'success', 'count' => count($rows), 'data' => $rows]);
    }

    // ---------------------------- DELETE OPERATION ----------------------------
    // Handles DELETE requests to remove a record from the selected table.
    if ($method === 'DELETE') {

        // A record ID is required to identify which record should be deleted.
        if (!$id) json_out(['status' => 'error', 'message' => 'id is required'], 400);

        // Builds the DELETE query using the table's configured primary key.
        $sql = "DELETE FROM `$table` WHERE $pk = ?";

        // Starts the parameter array with the requested record ID.
        $args = [$id];

        // If the user is a patient, adds an ownership condition.
        // This prevents a patient from deleting another patient's record.
        if ($isOwn) { $sql .= " AND $ownKey = ?"; $args[] = $user['patient_id']; }

        // Executes the prepared DELETE statement.
        $db->prepare($sql)->execute($args);

        // Returns a successful JSON response.
        json_out(['status' => 'success', 'message' => 'Deleted']);
    }

    // ---------------------------- PREPARE POST / PUT DATA ----------------------------
    // POST / PUT: keep only real columns, turn "" into NULL
    // Creates an array containing only valid database fields received in the JSON request.
    $data = [];

    // body() reads and decodes the incoming JSON request body.
    // Each submitted field is checked against the actual database column list.
    foreach (body() as $key => $value) {

        // Ignores fields that do not exist in the table.
        // Also prevents the primary key and automatic timestamp fields from being modified.
        if (in_array($key, $cols) && !in_array($key, [$pk, 'created_at', 'updated_at'])) $data[$key] = $value === '' ? null : $value;
    }

    // If the user is a patient and the table has a patient relationship,
    // forces patient_id to the logged-in user's own patient ID.
    // This prevents the frontend from choosing another patient's ID.
    if ($isOwn && $hasPatient) $data['patient_id'] = $user['patient_id'];   // patients can only write for themselves

    // Patients: calculate BMI from height (cm) and weight (kg)
    // If this is the patients table and both height and weight are provided,
    // calculates BMI using weight in kilograms and height in meters.
    if ($table === 'patients' && !empty($data['height']) && !empty($data['weight'])) {
        $data['bmi'] = round($data['weight'] / (($data['height'] / 100) ** 2), 2);
    }

    // Rejects the request if no valid data was received.
    if (!$data) json_out(['status' => 'error', 'message' => 'No data received'], 400);

    // ---------------------------- CREATE OPERATION ----------------------------
    // Handles POST requests to insert a new database record.
    if ($method === 'POST') {

        // Converts the submitted field names into SQL column identifiers.
        $names = '`' . implode('`, `', array_keys($data)) . '`';

        // Creates one question-mark placeholder for each submitted value.
        $marks = implode(', ', array_fill(0, count($data), '?'));

        // Executes the INSERT statement using the submitted values.
        // Prepared parameters help protect values from SQL injection.
        $db->prepare("INSERT INTO `$table` ($names) VALUES ($marks)")->execute(array_values($data));

        // Returns the newly created record's ID and HTTP status 201 (Created).
        json_out(['status' => 'success', 'id' => $db->lastInsertId()], 201);
    }

    // ---------------------------- UPDATE OPERATION ----------------------------
    // Handles PUT requests to update an existing database record.
    if ($method === 'PUT') {

        // An ID is required to identify the record being updated.
        if (!$id) json_out(['status' => 'error', 'message' => 'id is required'], 400);

        // Creates the SQL SET portion.
        // Each submitted column receives a question-mark parameter placeholder.
        $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));

        // Builds the UPDATE statement using the selected table and its primary key.
        $sql = "UPDATE `$table` SET $set WHERE $pk = ?";

        // Adds all submitted values first, followed by the record ID.
        $args = [...array_values($data), $id];

        // If the user is a patient, adds an ownership condition to the UPDATE query.
        if ($isOwn) { $sql .= " AND $ownKey = ?"; $args[] = $user['patient_id']; }

        // Executes the prepared UPDATE statement.
        $db->prepare($sql)->execute($args);

        // Returns a successful JSON response.
        json_out(['status' => 'success', 'message' => 'Updated']);
    }

    // If the request method is not GET, POST, PUT, or DELETE,
    // returns HTTP 405 (Method Not Allowed).
    json_out(['status' => 'error', 'message' => 'Method not allowed'], 405);

} catch (PDOException $e) {

    // Writes the actual database error into the server's error log.
    // This is useful for debugging without exposing database details to the user.
    error_log($e->getMessage());

    // Returns a general error message to the frontend.
    // HTTP 400 indicates that the request could not be processed.
    json_out(['status' => 'error', 'message' => 'Could not save. Check required fields and duplicates.'], 400);
}