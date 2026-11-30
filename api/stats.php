<?php
// stats.php
//  - fetch / ?format=json -> JSON numbers and chart data (same output as before)
//  - browser page visit   -> a designed analytics page
// Lives in: <project>/api/stats.php

// Loads the shared authentication system, database connection,
// session configuration, and helper functions.
require_once '../includes/auth.php';

// Page settings: paths from THIS file. Adjust if your folders differ.
$ROOT = '../';
$LOGIN_PAGE  = 'auth/login.php';
$LOGOUT_PAGE = 'auth/logout.php';

// These are the user roles that are allowed to access the Insights page and its API.
$ALLOWED = ['admin', 'doctor', 'staff', 'financial', 'datascientist', 'insurance'];

// Detects whether this request is a normal browser page visit.
// It must be a GET request, must not request JSON format,
// and the browser must accept HTML content.
$wantsHtml = $_SERVER['REQUEST_METHOD'] === 'GET'
    && !isset($_GET['format'])
    && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html');

/* --------------------------------------------------------------- PAGE */
// This section runs when someone opens stats.php as a normal browser page.
if ($wantsHtml) {

    // Tells the browser that the response contains HTML using UTF-8 encoding.
    header('Content-Type: text/html; charset=utf-8');

    // Gets the currently logged-in user's information from the session.
    $u = $_SESSION['user'] ?? null;

    // If no user is logged in, redirect them to the login page and stop execution.
    if (!$u) { header('Location: ' . $LOGIN_PAGE); exit; }

    // Finds the dashboard URL associated with the user's role.
    // If the role does not have a dashboard entry, it uses the project root.
    $home = isset(HOME[$u['role']]) ? $ROOT . 'dashboards/' . HOME[$u['role']] : $ROOT;

    // Checks whether the logged-in user's role is included in the allowed role list.
    // The third argument true makes the comparison type-sensitive.
    // Unauthorized roles are redirected to their own dashboard.
    if (!in_array($u['role'], $ALLOWED, true)) { header('Location: ' . $home); exit; }

    // Creates a helper function to safely escape values before displaying them in HTML.
    // This helps prevent HTML or JavaScript injection through user-controlled text.
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<!-- Defines the character encoding used by the page. -->
<meta charset="utf-8">

<!-- Makes the page responsive on mobile devices. -->
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Sets the browser tab title. -->
<title>Insights | Hospital Management</title>

<!-- Establishes early connections to Google's font servers to improve font loading speed. -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Loads the Sora font used throughout the Insights page. -->
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600&display=swap" rel="stylesheet">

<!-- Loads Chart.js, the JavaScript library used to draw the analytics charts. -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>

<style>
  /* Defines reusable colors and the main font for the entire page. */
  :root { --ice:#EAF3F6; --ink:#0B2A3C; --soft:#3E5A6B; --signal:#00A3A1; --deep:#007B7A; --line:#C9DCE3; --alert:#B3312F; --font:"Sora","Segoe UI",system-ui,sans-serif; }

  /* Applies border-box sizing and removes the default margin from all elements. */
  * { box-sizing:border-box; margin:0; }

  /* Sets the overall page font, background, text color, line spacing, and font smoothing. */
  body { font-family:var(--font); background:var(--ice); color:var(--ink); line-height:1.5; -webkit-font-smoothing:antialiased; }

  /* Styles the top navigation bar, including its dark background and grid pattern. */
  .top { background:var(--ink); color:#fff; height:60px; padding:0 24px; display:flex; align-items:center; gap:20px;
         background-image:linear-gradient(rgba(191,233,234,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(191,233,234,.07) 1px,transparent 1px); background-size:32px 32px; }

  /* Aligns the hospital brand icon and text horizontally. */
  .brand { display:flex; align-items:center; gap:10px; font-weight:600; }

  /* Creates the square background behind the hospital logo. */
  .mark { width:30px; height:30px; border-radius:8px; background:var(--signal); display:grid; place-items:center; }

  /* Controls the size of the SVG logo inside the brand mark. */
  .mark svg { width:18px; height:18px; }

  /* Pushes the navigation links to the right side of the top bar. */
  .top nav { margin-left:auto; display:flex; align-items:center; gap:18px; font-size:.9rem; }

  /* Sets the default appearance of navigation links. */
  .top a { color:#CFE3EA; text-decoration:none; }

  /* Changes navigation link color when hovered or marked as active. */
  .top a:hover,.top a.on { color:#fff; }

  /* Adds an underline to the currently active navigation page. */
  .top a.on { border-bottom:2px solid var(--signal); padding-bottom:3px; }

  /* Styles the logged-in user's name and role in the navigation bar. */
  .who { color:#A9C4D0; font-size:.85rem; }

  /* Centers the main content and controls its maximum width and spacing. */
  main { max-width:1280px; margin:0 auto; padding:30px 24px 64px; }

  /* Arranges the Insights heading, timestamp, and refresh button in one flexible row. */
  .title { display:flex; justify-content:space-between; align-items:end; gap:16px; flex-wrap:wrap; margin-bottom:24px; }

  /* Styles the main Insights heading. */
  h1 { font-size:1.8rem; font-weight:500; letter-spacing:-.015em; }

  /* Styles the smaller descriptive text below the page heading. */
  .sub { color:var(--soft); font-size:.92rem; }

  /* Defines the general appearance of the Refresh button. */
  .btn { border:1px solid var(--line); background:#fff; color:var(--ink); font:inherit; font-size:.9rem; padding:9px 16px; border-radius:10px; cursor:pointer; }

  /* Highlights the Refresh button when the pointer moves over it. */
  .btn:hover { border-color:var(--signal); }

  /* Adds a visible outline when the button receives keyboard focus. */
  .btn:focus-visible { outline:3px solid var(--signal); }

  /* Styles the headings used to separate KPI groups such as People and Billing. */
  h2.group { font-size:.95rem; font-weight:600; margin:26px 0 12px; color:var(--soft); }

  /* Creates a responsive grid for the KPI summary cards. */
  .kpis { display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:14px; }

  /* Styles each individual KPI card. */
  .kpi { background:#fff; border:1px solid var(--line); border-radius:14px; padding:16px 18px; }

  /* Styles the large numerical value displayed inside a KPI card. */
  .kpi .n { font-size:1.75rem; font-weight:500; letter-spacing:-.02em; }

  /* Styles the descriptive label beneath each KPI number. */
  .kpi .l { font-size:.85rem; color:var(--soft); margin-top:2px; }

  /* Gives highlighted KPI cards a dark background and contrasting text colors. */
  .kpi.hot { background:var(--ink); border-color:var(--ink); }
  .kpi.hot .n { color:#7FE3E1; }
  .kpi.hot .l { color:#A9C4D0; }

  /* Creates a responsive grid for the charts. */
  .charts { display:grid; grid-template-columns:repeat(auto-fill,minmax(360px,1fr)); gap:18px; margin-top:6px; }

  /* Styles the white container surrounding each chart. */
  .chart { background:#fff; border:1px solid var(--line); border-radius:14px; padding:18px; }

  /* Styles the title displayed above each chart. */
  .chart h3 { font-size:.95rem; font-weight:600; margin-bottom:12px; }

  /* Sets a fixed-height area in which each chart is displayed. */
  .chart .box { position:relative; height:250px; }

  /* Centers the message displayed when a chart has no available data. */
  .none { display:grid; place-items:center; height:100%; color:var(--soft); font-size:.9rem; }

  /* Styles the error message shown if the analytics data cannot be loaded. */
  .err { background:#FBECEB; border:1px solid #F0C4C3; color:var(--alert); padding:14px 16px; border-radius:12px; }

  /* Creates animated placeholder cards while the analytics data is loading. */
  .skeleton { height:92px; border-radius:14px; background:linear-gradient(90deg,#DDEAEF,#EEF5F7,#DDEAEF); background-size:200% 100%; animation:sh 1.4s linear infinite; }

  /* Moves the skeleton background to create a loading animation. */
  @keyframes sh { to { background-position:-200% 0; } }

  /* Adjusts the chart layout and hides the user label on smaller screens. */
  @media (max-width:640px) { .charts { grid-template-columns:1fr; } .who { display:none; } }

  /* Disables the skeleton animation for users who prefer reduced motion. */
  @media (prefers-reduced-motion:reduce) { .skeleton { animation:none; } }
</style>
</head><body>
<!-- Top navigation area containing the application name, user details, and page links. -->
<header class="top">

  <!-- Displays the hospital logo and application name. -->
  <div class="brand"><span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0B2A3C" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>Hospital Management</div>

  <!-- Navigation links for the logged-in user. -->
  <nav>

    <!-- Displays the current user's name and role safely. -->
    <span class="who"><?= $e($u['name'] ?? '') ?> · <?= $e(ucfirst($u['role'])) ?></span>

    <!-- Takes the user to their role-specific dashboard. -->
    <a href="<?= $e($home) ?>">Dashboard</a>

    <!-- Opens the records management page. -->
    <a href="crud.php">Records</a>

    <!-- Marks the current Insights page as active. -->
    <a href="stats.php" class="on">Insights</a>

    <!-- Opens the logout endpoint to sign the user out. -->
    <a href="<?= $e($LOGOUT_PAGE) ?>">Sign out</a>
  </nav>
</header>

<!-- Main container holding the analytics heading, KPI cards, and charts. -->
<main>

  <!-- Page heading area with the data update time and refresh button. -->
  <div class="title">
    <div>
      <h1>Insights</h1>

      <!-- JavaScript updates this text after analytics data has loaded. -->
      <p class="sub" id="stamp">Loading the latest numbers...</p>
    </div>

    <!-- Clicking this button reloads the analytics data from the API. -->
    <button class="btn" id="refresh">Refresh</button>
  </div>

  <!-- JavaScript replaces this container with KPI cards and charts. -->
  <!-- Skeleton elements are temporary loading placeholders. -->
  <div id="root"><div class="kpis"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div></div>
</main>

<script>
  // Gets the main HTML container where KPI cards and charts will be displayed.
  const root = document.getElementById('root');

  // Defines the colors used by the charts.
  const PALETTE = ['#00A3A1', '#0B2A3C', '#7FC8C6', '#3E5A6B', '#C98A1B', '#B3312F', '#8FB5C4'];

  // Converts a value into a number and formats it with locale-specific separators.
  // maximumFractionDigits: 1 means the displayed number has at most one decimal place.
  const num = v => Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 });

  // Defines the KPI groups and the database statistics shown in each group.
  // Each item contains the API data key, the label shown on the page,
  // and optionally a third value that marks a KPI as highlighted.
  const GROUPS = [
    ['People', [['patients', 'Patients'], ['doctors', 'Active doctors'], ['staff', 'Active staff']]],
    ['Today', [['appointments_today', 'Appointments today', 1], ['checked_in', 'Checked in'], ['prescriptions', 'Active prescriptions'], ['reminders', 'Open reminders']]],
    ['Billing', [['revenue', 'Total billed'], ['collected', 'Collected'], ['pending_bills', 'Pending bills']]],
    ['Insurance', [['claims', 'Claims'], ['pending_claims', 'Pending claims'], ['approved_claims', 'Approved claims'], ['rejection_rate', 'Rejection rate (%)']]],
    ['Clinical AI', [['predictions', 'Predictions'], ['avg_confidence', 'Average confidence (%)'], ['investigations', 'Investigations']]],
  ];

  // Defines the charts that will be displayed.
  // Each entry contains the API chart key, the chart title, and the Chart.js chart type.
  const CHARTS = [
    ['patients_by_month', 'New patients per month', 'line'], ['revenue_by_month', 'Billing per month', 'bar'],
    ['diseases', 'Top predicted conditions', 'bar-h'], ['age_groups', 'Patients by age group', 'bar'],
    ['payment_status', 'Bill status', 'doughnut'], ['claim_status', 'Claim status', 'doughnut'], ['severity', 'Prediction severity', 'doughnut'],
  ];

  // Helper function that creates an HTML element.
  // tag is the HTML tag name, cls is an optional CSS class,
  // and text is optional text content for the element.
  function el(tag, cls, text) { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }

  // Stores the Chart.js chart objects currently displayed on the page.
  // These objects are destroyed before new charts are created.
  let instances = [];

  // Creates and configures one Chart.js chart.
  // canvas is the HTML canvas element, type is the chart type,
  // and obj contains the chart labels and their corresponding values.
  function chart(canvas, type, obj) {

    // Uses the object's property names as chart labels.
    const labels = Object.keys(obj);

    // Uses the object's values as numerical chart data.
    const values = Object.values(obj).map(Number);

    // Checks whether the chart is a doughnut chart.
    // Doughnut charts use multiple colors from the palette.
    const round = type === 'doughnut';

    // Builds the Chart.js configuration object.
    const cfg = {
      // Converts the custom bar-h type into a normal bar chart.
      type: type === 'bar-h' ? 'bar' : type,

      // Supplies labels and values to the chart.
      data: { labels, datasets: [{ data: values, backgroundColor: round ? PALETTE : '#00A3A1', borderColor: type === 'line' ? '#00A3A1' : undefined, borderWidth: type === 'line' ? 2.5 : 0, borderRadius: round ? 0 : 6, tension: .35, pointRadius: type === 'line' ? 3 : 0, fill: false }] },

      // Defines how the chart should look and behave.
      options: {
        // Uses the y-axis for categories in horizontal bar charts.
        indexAxis: type === 'bar-h' ? 'y' : 'x',

        // Makes the chart resize according to its container.
        responsive: true,

        // Prevents Chart.js from forcing its own aspect ratio.
        maintainAspectRatio: false,

        // Configures the chart legend.
        plugins: { legend: { display: round, position: 'bottom', labels: { boxWidth: 12, font: { family: 'Sora' } } } },

        // Hides grid lines on the x-axis and starts the y-axis at zero.
        // Doughnut charts do not need these axis settings.
        scales: round ? {} : { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#E3EDF1' } } },

        // Sets the empty center area of doughnut charts to 62%.
        cutout: round ? '62%' : undefined
      }
    };

    // Creates and returns the Chart.js chart using the canvas and configuration.
    return new Chart(canvas, cfg);
  }

  // Draws all KPI cards and charts using the data received from the API.
  function draw(data) {

    // Destroys the previous chart instances to prevent duplicate charts
    // and unnecessary memory usage when the page is refreshed.
    instances.forEach(c => c.destroy()); instances = [];

    // Removes the previous content from the main analytics container.
    root.replaceChildren();

    // Loops through each KPI group, such as People, Today, Billing, and Insurance.
    GROUPS.forEach(([name, items]) => {

      // Adds the current group heading to the page.
      root.appendChild(el('h2', 'group', name));

      // Creates a container for the KPI cards in this group.
      const wrap = el('div', 'kpis');

      // Loops through every KPI item in the current group.
      items.forEach(([key, label, hot]) => {

        // Creates a KPI card.
        // The hot class is added when the optional hot value is truthy.
        const k = el('div', 'kpi' + (hot ? ' hot' : ''));

        // Adds the numerical value and its descriptive label to the card.
        // If the API does not provide a value, zero is displayed.
        k.append(el('div', 'n', num(data.stats[key] ?? 0)), el('div', 'l', label));

        // Adds the completed KPI card to its group container.
        wrap.appendChild(k);
      });

      // Adds the complete KPI group to the page.
      root.appendChild(wrap);
    });

    // Adds a separate heading for the chart section.
    root.appendChild(el('h2', 'group', 'Trends'));

    // Creates the grid that will contain all chart cards.
    const grid = el('div', 'charts');

    // Loops through the chart definitions stored in CHARTS.
    CHARTS.forEach(([key, title, type]) => {

      // Creates an individual chart card and its chart display area.
      const card = el('div', 'chart'), box = el('div', 'box');

      // Adds the chart title and chart area to the card.
      card.appendChild(el('h3', '', title)); card.appendChild(box);

      // Gets the chart data from the API response.
      // If the requested chart data is missing, an empty object is used.
      const obj = (data.charts && data.charts[key]) || {};

      // Checks whether the chart has any data to display.
      if (!Object.keys(obj).length) box.appendChild(el('div', 'none', 'No data yet'));

      // If chart data exists, creates a canvas and draws the chart.
      // The chart instance is saved in instances so it can be destroyed later.
      else { const c = document.createElement('canvas'); box.appendChild(c); instances.push(chart(c, type, obj)); }

      // Adds the completed chart card to the chart grid.
      grid.appendChild(card);
    });

    // Adds all chart cards to the main analytics container.
    root.appendChild(grid);

    // Updates the page timestamp to show when the data was last loaded.
    document.getElementById('stamp').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  // Loads the latest analytics data from the PHP JSON API.
  async function load() {
    try {

      // Sends a GET request to the current stats.php page with format=json.
      // This makes PHP execute the API section instead of returning the HTML page.
      const res = await fetch(location.pathname + '?format=json', { credentials: 'same-origin' });

      // Converts the JSON response from the server into a JavaScript object.
      const data = await res.json();

      // Checks both the HTTP response and the application's status value.
      // If either indicates failure, an error is thrown.
      if (!res.ok || data.status !== 'success') throw new Error(data.message || 'Could not load the numbers.');

      // Sends the received statistics and chart data to the draw() function.
      draw(data);
    } catch (err) {

      // If loading fails, displays an error message instead of the KPI cards.
      root.replaceChildren(el('div', 'err', err.message || 'Could not load the numbers. Try again.'));

      // Updates the timestamp area to indicate that the data was not updated.
      document.getElementById('stamp').textContent = 'Not updated';
    }
  }

  // Connects the Refresh button to the load() function.
  // Clicking Refresh requests the latest statistics again.
  document.getElementById('refresh').onclick = load;

  // Calls load() immediately when the page opens.
  load();
</script>
</body>
</html>
<?php
    // Stops PHP execution after the HTML page has been sent to the browser.
    // This prevents the API section below from running for a normal page visit.
    exit;
}

/* ---------------------------------------------------------------- API */
// This section handles JSON requests from the dashboards.
// It calculates the statistics and chart data using database queries.

// Checks that the user is logged in and has one of the allowed roles.
require_api_login($ALLOWED);

// Gets the PDO database connection using the shared db() function.
$db = db();

// Helper function that executes a SQL query and returns its first column.
// If the returned value is empty or false, it returns zero.
function one(PDO $db, string $sql) { return $db->query($sql)->fetchColumn() ?: 0; }

// Helper function for queries that return two columns.
// It converts the results into an associative array:
// the first column becomes each key, and the second column becomes its value.
// Example: ['January' => 10, 'February' => 15].
function pairs(PDO $db, string $sql): array { return $db->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR); }

// Counts all insurance claims in the database.
$claims = one($db, 'SELECT COUNT(*) FROM insurance_claims');

// Counts the insurance claims whose current status is Rejected.
$rejected = one($db, "SELECT COUNT(*) FROM insurance_claims WHERE status = 'Rejected'");

// Sends the complete statistics and chart data to the frontend as JSON.
// json_out() sets the HTTP response code and JSON content type,
// outputs the data, and stops PHP execution.
json_out([
    // Indicates that the API request completed successfully.
    'status' => 'success',

    // Contains the numerical values used to create the KPI cards.
    'stats' => [

        // Total number of registered patients.
        'patients'            => one($db, 'SELECT COUNT(*) FROM patients'),

        // Number of doctors whose is_active value is 1.
        'doctors'             => one($db, 'SELECT COUNT(*) FROM doctors WHERE is_active = 1'),

        // Number of staff members whose is_active value is 1.
        'staff'               => one($db, 'SELECT COUNT(*) FROM staff WHERE is_active = 1'),

        // Counts appointments scheduled for the current database date.
        'appointments_today'  => one($db, 'SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()'),

        // Counts today's appointments whose status is Confirmed.
        // The dashboard labels this value as Checked in.
        'checked_in'          => one($db, "SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status = 'Confirmed'"),

        // Counts prescriptions marked as active.
        'prescriptions'       => one($db, 'SELECT COUNT(*) FROM prescriptions WHERE is_active = 1'),

        // Counts bills that are still pending payment.
        'pending_bills'       => one($db, "SELECT COUNT(*) FROM billing WHERE payment_status = 'Pending'"),

        // Calculates the total billed amount, excluding cancelled bills.
        // round(..., 2) keeps the result to two decimal places.
        'revenue'             => round(one($db, "SELECT SUM(total_amount) FROM billing WHERE payment_status <> 'Cancelled'"), 2),

        // Calculates the total amount paid by patients plus the amount covered by insurance.
        'collected'           => round(one($db, 'SELECT SUM(patient_paid + insurance_covered) FROM billing'), 2),

        // Uses the previously calculated total number of insurance claims.
        'claims'              => $claims,

        // Counts claims that have been submitted or are currently under review.
        'pending_claims'      => one($db, "SELECT COUNT(*) FROM insurance_claims WHERE status IN ('Submitted', 'Under Review')"),

        // Counts claims that have been approved or paid.
        'approved_claims'     => one($db, "SELECT COUNT(*) FROM insurance_claims WHERE status IN ('Approved', 'Paid')"),

        // Calculates the percentage of rejected claims.
        // If there are no claims, the rejection rate is set to zero to avoid division by zero.
        'rejection_rate'      => $claims ? round($rejected / $claims * 100, 1) : 0,

        // Counts all disease prediction records.
        'predictions'         => one($db, 'SELECT COUNT(*) FROM disease_predictions'),

        // Calculates the average confidence score of all disease predictions.
        'avg_confidence'      => round(one($db, 'SELECT AVG(confidence_score) FROM disease_predictions'), 1),

        // Counts all investigation records.
        'investigations'      => one($db, 'SELECT COUNT(*) FROM investigations'),

        // Counts health reminders that have not yet been completed.
        'reminders'           => one($db, 'SELECT COUNT(*) FROM health_reminders WHERE is_completed = 0'),
    ],

    // Contains grouped database results used to draw the charts.
    'charts' => [

        // Groups patients by the month they were created.
        // DATE_FORMAT converts created_at into a year-month label.
        // COUNT(*) calculates the number of patients in each month.
        'patients_by_month' => pairs($db, "SELECT DATE_FORMAT(created_at, '%Y-%m'), COUNT(*) FROM patients GROUP BY 1 ORDER BY 1"),

        // Groups disease predictions by predicted disease.
        // Counts each disease and returns the six most frequently predicted conditions.
        'diseases'          => pairs($db, 'SELECT predicted_disease, COUNT(*) FROM disease_predictions GROUP BY 1 ORDER BY 2 DESC LIMIT 6'),

        // Groups billing records by month and calculates the total billed amount per month.
        'revenue_by_month'  => pairs($db, "SELECT DATE_FORMAT(bill_date, '%Y-%m'), SUM(total_amount) FROM billing GROUP BY 1 ORDER BY 1"),

        // Groups bills according to their payment status and counts each status.
        'payment_status'    => pairs($db, 'SELECT payment_status, COUNT(*) FROM billing GROUP BY 1'),

        // Groups insurance claims according to their status and counts each status.
        'claim_status'      => pairs($db, 'SELECT status, COUNT(*) FROM insurance_claims GROUP BY 1'),

        // Groups patients into age ranges and counts how many patients belong to each range.
        // The inner query calculates each patient's current age from date_of_birth.
        // The outer query assigns the age to a group and counts patients in each group.
        'age_groups'        => pairs($db, "SELECT CASE WHEN age < 18 THEN '0-17' WHEN age < 36 THEN '18-35' WHEN age < 56 THEN '36-55' ELSE '56+' END g, COUNT(*)
                                           FROM (SELECT TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) age FROM patients) x GROUP BY 1 ORDER BY 1"),

        // Groups disease predictions by severity level and counts each severity category.
        'severity'          => pairs($db, 'SELECT severity_level, COUNT(*) FROM disease_predictions GROUP BY 1'),
    ],
]);