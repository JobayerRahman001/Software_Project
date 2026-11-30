<?php
// predict.php
// POST (JSON) -> rule-based symptom checker API
// GET (browser) -> symptom checker webpage
// Simple rule-based symptom checker. Replace $RULES with a real model later.

// SIDE NOTE: Loads authentication and session information.
require_once '../../includes/auth.php';

// SIDE NOTE: Defines page navigation paths.
$ROOT = '../../';
$LOGIN_PAGE  = '../auth/login.php';
$LOGOUT_PAGE = '../auth/logout.php';

/* ---------------------------------------------------------------- PAGE */

// SIDE NOTE: GET requests display the symptom checker webpage.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    header('Content-Type: text/html; charset=utf-8');

    // SIDE NOTE: Gets the logged-in user's session information.
    $u = $_SESSION['user'] ?? null;

    // SIDE NOTE: Redirects unauthenticated users to login.
    if (!$u) { header('Location: ' . $LOGIN_PAGE); exit; }

    // SIDE NOTE: Escapes output to prevent HTML injection and XSS.
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

    // SIDE NOTE: Determines the dashboard URL based on user role.
    $home = isset(HOME[$u['role']]) ? $ROOT . 'dashboards/' . HOME[$u['role']] : $ROOT;

    // SIDE NOTE: Checks whether the current user is a patient.
    $isPatient = $u['role'] === 'patient';

    ?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Symptom checker | Hospital Management</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600&display=swap" rel="stylesheet">

<!-- SIDE NOTE: CSS controls the webpage design and layout. -->

<style>

  /* SIDE NOTE: Defines reusable colors and font variables. */
  :root {
    --ice:#EAF3F6;
    --ink:#0B2A3C;
    --soft:#3E5A6B;
    --signal:#00A3A1;
    --deep:#007B7A;
    --line:#C9DCE3;
    --alert:#B3312F;
    --warn:#9A6408;
    --ok:#0A7A5C;
    --font:"Sora","Segoe UI",system-ui,sans-serif;
  }

  /* SIDE NOTE: Removes default margins and applies consistent box sizing. */
  * {
    box-sizing:border-box;
    margin:0;
  }

  /* SIDE NOTE: Sets the overall webpage font, background, and text color. */
  body {
    font-family:var(--font);
    background:var(--ice);
    color:var(--ink);
    line-height:1.55;
    -webkit-font-smoothing:antialiased;
  }

  /* SIDE NOTE: Styles the top navigation/header bar. */
  .top {
    background:var(--ink);
    color:#fff;
    height:60px;
    padding:0 24px;
    display:flex;
    align-items:center;
    gap:20px;
    background-image:linear-gradient(rgba(191,233,234,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(191,233,234,.07) 1px,transparent 1px);
    background-size:32px 32px;
  }

  /* SIDE NOTE: Aligns the hospital logo and brand name. */
  .brand {
    display:flex;
    align-items:center;
    gap:10px;
    font-weight:600;
  }

  .mark {
    width:30px;
    height:30px;
    border-radius:8px;
    background:var(--signal);
    display:grid;
    place-items:center;
  }

  .mark svg {
    width:18px;
    height:18px;
  }

  /* SIDE NOTE: Places navigation links on the right side. */
  .top nav {
    margin-left:auto;
    display:flex;
    align-items:center;
    gap:18px;
    font-size:.9rem;
  }

  .top a {
    color:#CFE3EA;
    text-decoration:none;
  }

  .top a:hover {
    color:#fff;
  }

  .who {
    color:#A9C4D0;
    font-size:.85rem;
  }

  /* SIDE NOTE: Centers the main content and limits its width. */
  main {
    max-width:1080px;
    margin:0 auto;
    padding:32px 24px 64px;
  }

  h1 {
    font-size:1.8rem;
    font-weight:500;
    letter-spacing:-.015em;
  }

  .lead {
    color:var(--soft);
    margin:6px 0 26px;
    max-width:60ch;
  }

  /* SIDE NOTE: Creates the two-column layout for input and results. */
  .grid {
    display:grid;
    grid-template-columns:minmax(0,1fr) minmax(0,1fr);
    gap:22px;
    align-items:start;
  }

  /* SIDE NOTE: Styles the main content cards. */
  .card {
    background:#fff;
    border:1px solid var(--line);
    border-radius:14px;
    padding:22px;
  }

  .card h2 {
    font-size:1.05rem;
    font-weight:600;
    margin-bottom:14px;
  }

  label {
    display:block;
    font-size:.9rem;
    font-weight:500;
    margin-bottom:6px;
  }

  /* SIDE NOTE: Styles the symptom textarea and Patient ID input. */
  textarea,input {
    width:100%;
    font:inherit;
    color:var(--ink);
    background:#fff;
    border:1px solid var(--line);
    border-radius:12px;
    padding:14px 16px;
  }

  textarea {
    min-height:130px;
    resize:vertical;
  }

  input {
    height:48px;
    padding:0 16px;
  }

  textarea:focus,input:focus {
    outline:none;
    border-color:var(--signal);
    box-shadow:0 0 0 4px rgba(0,163,161,.18);
  }

  /* SIDE NOTE: Displays common symptoms as selectable buttons. */
  .chips {
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    margin:14px 0 18px;
  }

  .chip {
    border:1px solid var(--line);
    background:var(--ice);
    color:var(--ink);
    font:inherit;
    font-size:.85rem;
    padding:7px 13px;
    border-radius:999px;
    cursor:pointer;
    transition:background .15s,border-color .15s;
  }

  .chip:hover {
    border-color:var(--signal);
  }

  .chip[aria-pressed="true"] {
    background:var(--ink);
    color:#fff;
    border-color:var(--ink);
  }

  .chip:focus-visible {
    outline:3px solid var(--signal);
    outline-offset:2px;
  }

  .field {
    margin-top:16px;
  }

  /* SIDE NOTE: Styles the Check Symptoms button. */
  .btn {
    width:100%;
    height:52px;
    margin-top:20px;
    border:0;
    border-radius:12px;
    background:var(--signal);
    color:#fff;
    font:inherit;
    font-weight:600;
    font-size:1rem;
    cursor:pointer;
    transition:background .15s;
  }

  .btn:hover {
    background:var(--deep);
  }

  .btn[disabled] {
    opacity:.7;
    cursor:progress;
  }

  .btn:focus-visible {
    outline:3px solid var(--ink);
    outline-offset:3px;
  }

  /* SIDE NOTE: Displays validation and server error messages. */
  .msg {
    display:none;
    margin-top:14px;
    padding:12px 14px;
    border-radius:10px;
    font-size:.9rem;
    background:#FBECEB;
    color:var(--alert);
    border:1px solid #F0C4C3;
  }

  .msg.show {
    display:block;
  }

  .empty {
    text-align:center;
    color:var(--soft);
    padding:40px 10px;
  }

  .empty svg {
    width:140px;
    height:48px;
    margin-bottom:10px;
  }

  /* SIDE NOTE: Highlights high-severity results. */
  .urgent {
    background:#FBECEB;
    border:1px solid #F0C4C3;
    color:var(--alert);
    border-radius:12px;
    padding:14px 16px;
    margin-bottom:14px;
    font-weight:500;
  }

  /* SIDE NOTE: Styles each predicted disease result card. */
  .result {
    border:1px solid var(--line);
    border-radius:12px;
    padding:16px;
    margin-bottom:12px;
  }

  .result:first-of-type {
    border-color:var(--signal);
  }

  .head {
    display:flex;
    justify-content:space-between;
    gap:10px;
    align-items:center;
  }

  .head h3 {
    font-size:1.05rem;
    font-weight:600;
  }

  .pill {
    font-size:.78rem;
    font-weight:600;
    padding:3px 11px;
    border-radius:999px;
  }

  .pill.Low {
    background:#E3F6F1;
    color:var(--ok);
  }

  .pill.Medium {
    background:#FCF1D8;
    color:var(--warn);
  }

  .pill.High {
    background:#FBECEB;
    color:var(--alert);
  }

  /* SIDE NOTE: Creates the confidence progress bar. */
  .bar {
    height:8px;
    background:var(--ice);
    border-radius:4px;
    margin:12px 0 6px;
    overflow:hidden;
  }

  .bar i {
    display:block;
    height:100%;
    background:var(--signal);
    border-radius:4px;
    width:0;
    transition:width .6s ease;
  }

  .conf {
    font-size:.82rem;
    color:var(--soft);
  }

  .adv {
    margin-top:10px;
    font-size:.92rem;
  }

  .note {
    font-size:.8rem;
    color:var(--soft);
    margin-top:14px;
  }

  /* SIDE NOTE: Makes the layout responsive for smaller screens. */
  @media (max-width:820px) {
    .grid {
      grid-template-columns:1fr;
    }

    .who {
      display:none;
    }
  }

  /* SIDE NOTE: Respects users who prefer reduced motion. */
  @media (prefers-reduced-motion:reduce) {
    .bar i {
      transition:none;
    }
  }

</style>
</head>

<body>

<!-- SIDE NOTE: Header containing hospital name and navigation links. -->
<header class="top">

  <div class="brand">
    <span class="mark" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="#0B2A3C" stroke-width="2.6" stroke-linecap="round">
        <path d="M12 5v14M5 12h14"/>
      </svg>
    </span>
    Hospital Management
  </div>

  <nav>
    <span class="who">
      <?= $e($u['name'] ?? '') ?> · <?= $e(ucfirst($u['role'])) ?>
    </span>

    <a href="<?= $e($home) ?>">Dashboard</a>
    <a href="<?= $e($LOGOUT_PAGE) ?>">Sign out</a>
  </nav>

</header>

<!-- SIDE NOTE: Main content of the symptom checker page. -->
<main>

  <h1>Symptom checker</h1>

  <p class="lead">
    Describe what you are feeling. We compare it with known patterns and suggest what to do next.
  </p>

  <div class="grid">

    <!-- SIDE NOTE: Left card contains the symptom input form. -->
    <section class="card" aria-labelledby="h-in">

      <h2 id="h-in">Your symptoms</h2>

      <label for="symptoms">What are you experiencing?</label>

      <!-- SIDE NOTE: User enters symptoms here. -->
      <textarea id="symptoms" placeholder="For example: fever and a dry cough since yesterday"></textarea>

      <!-- SIDE NOTE: JavaScript dynamically creates common symptom buttons here. -->
      <div class="chips" id="chips" role="group" aria-label="Common symptoms"></div>

      <!-- SIDE NOTE: Only non-patient users can enter a Patient ID. -->
      <?php if (!$isPatient): ?>

      <div class="field">
        <label for="pid">Patient ID</label>
        <input id="pid" type="number" min="1" placeholder="Needed to save the result to a patient record">
      </div>

      <?php endif; ?>

      <!-- SIDE NOTE: Displays validation and error messages. -->
      <div class="msg" id="msg" role="alert" aria-live="assertive"></div>

      <!-- SIDE NOTE: Submits symptoms for checking. -->
      <button class="btn" id="go">Check symptoms</button>

      <p class="note">
        This is a guide, not a diagnosis. If symptoms are severe or getting worse, contact a doctor or emergency services.
      </p>

    </section>

    <!-- SIDE NOTE: Right card displays possible disease matches. -->
    <section class="card" aria-labelledby="h-out" aria-live="polite">

      <h2 id="h-out">Possible matches</h2>

      <div id="out">

        <div class="empty">

          <svg viewBox="0 0 140 48" fill="none" stroke="#00A3A1" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M0 26H40L46 26L52 14L58 26H66L72 30L80 4L88 42L94 26H140"/>
          </svg>

          <p>Results appear here once you check your symptoms.</p>

        </div>

      </div>

    </section>

  </div>

</main>

<!-- SIDE NOTE: JavaScript handles symptom selection, validation, API requests, and results. -->

<script>

  // SIDE NOTE: Helper function to find an HTML element using its ID.
  const $ = id => document.getElementById(id);

  // SIDE NOTE: Stores references to important webpage elements.
  const box = $('symptoms'), out = $('out'), msg = $('msg'), go = $('go');

  // SIDE NOTE: List of common symptoms shown as quick-selection buttons.
  const COMMON = ['fever', 'cough', 'headache', 'fatigue', 'chest pain', 'sore throat', 'rash', 'itch'];

  // SIDE NOTE: Splits entered symptoms, removes extra spaces, and converts them to lowercase.
  function parts() {
    return box.value.split(/[,\n]+/).map(s => s.trim().toLowerCase()).filter(Boolean);
  }

  // SIDE NOTE: Updates the selected/unselected status of symptom buttons.
  function syncChips() {
    const have = parts();

    document.querySelectorAll('.chip').forEach(c =>
      c.setAttribute('aria-pressed', have.includes(c.dataset.s))
    );
  }

  // SIDE NOTE: Creates clickable buttons for each common symptom.
  COMMON.forEach(s => {

    const b = document.createElement('button');

    b.type = 'button';
    b.className = 'chip';
    b.dataset.s = s;
    b.textContent = s;
    b.setAttribute('aria-pressed', 'false');

    // SIDE NOTE: Adds or removes the selected symptom from the textarea.
    b.onclick = () => {

      const have = parts();

      box.value = (have.includes(s) ? have.filter(x => x !== s) : [...have, s]).join(', ');

      syncChips();
      msg.classList.remove('show');

    };

    $('chips').appendChild(b);

  });

  // SIDE NOTE: Synchronizes symptom buttons whenever the user types manually.
  box.addEventListener('input', () => {
    syncChips();
    msg.classList.remove('show');
  });

  // SIDE NOTE: Helper function to create HTML elements dynamically.
  function el(tag, cls, text) {
    const n = document.createElement(tag);

    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;

    return n;
  }

  // SIDE NOTE: Displays predictions received from the PHP API.
  function render(list) {

    // Clears previous results.
    out.replaceChildren();

    // SIDE NOTE: Displays an urgent warning if any prediction has High severity.
    if (list.some(p => p.severity === 'High'))
      out.appendChild(el('div', 'urgent', 'Some of these results need prompt attention. Seek medical help now.'));

    // SIDE NOTE: Creates a separate result card for every prediction.
    list.forEach(p => {

      const card = el('div', 'result'), head = el('div', 'head');

      head.append(
        el('h3', '', p.disease),
        el('span', 'pill ' + p.severity, p.severity + ' severity')
      );

      const bar = el('div', 'bar'), fill = el('i');

      bar.appendChild(fill);

      card.append(
        head,
        bar,
        el('div', 'conf', 'Match confidence ' + Number(p.confidence).toFixed(1) + '%'),
        el('p', 'adv', p.suggestions)
      );

      out.appendChild(card);

      // SIDE NOTE: Animates the confidence bar according to the confidence percentage.
      requestAnimationFrame(() => fill.style.width = Math.min(100, p.confidence) + '%');

    });

  }

  // SIDE NOTE: Runs when the user clicks the Check symptoms button.
  go.addEventListener('click', async () => {

    msg.classList.remove('show');

    // SIDE NOTE: Gets the symptoms entered by the user.
    const symptoms = box.value.trim();

    // SIDE NOTE: Prevents submission if the symptom field is empty.
    if (!symptoms) {
      msg.textContent = 'Describe at least one symptom.';
      msg.classList.add('show');
      box.focus();
      return;
    }

    // SIDE NOTE: Creates the JSON request data.
    const payload = { symptoms };

    // SIDE NOTE: Adds Patient ID if the field exists and contains a value.
    const pid = $('pid');

    if (pid && pid.value) payload.patient_id = pid.value;

    // SIDE NOTE: Disables the button while processing the request.
    go.disabled = true;
    go.textContent = 'Checking...';

    try {

      // SIDE NOTE: Sends symptoms to the same PHP file through a POST request.
      const res = await fetch(location.pathname, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(payload)
      });

      // SIDE NOTE: Reads the JSON response from the server.
      const data = await res.json().catch(() => ({}));

      // SIDE NOTE: Displays predictions if the API returns success.
      if (res.ok && data.status === 'success')
        render(data.predictions);

      else {
        msg.textContent = data.message || 'Something went wrong. Try again.';
        msg.classList.add('show');
      }

    } catch (err) {

      // SIDE NOTE: Handles network or server communication errors.
      msg.textContent = 'Cannot reach the server. Check your connection and try again.';
      msg.classList.add('show');

    }

    // SIDE NOTE: Re-enables the button after processing.
    go.disabled = false;
    go.textContent = 'Check symptoms';

  });

</script>

</body>
</html>

<?php

    exit;
}

/* ---------------------------------------------------------------- API */

// SIDE NOTE: The GET webpage section has ended. The remaining code handles POST API requests.

// SIDE NOTE: Checks API authentication and gets the logged-in user information.
$user = require_api_login();

// [keywords that must ALL appear, disease, confidence %, advice, severity]

// SIDE NOTE: Defines the rule-based symptom matching system.
// Each rule contains:
// 1. Required keywords
// 2. Disease name
// 3. Confidence percentage
// 4. Medical suggestions
// 5. Severity level

$RULES = [

    [['fever', 'cough'],       'Influenza (Flu)', 85.5, 'Rest, hydration, antiviral medication', 'Medium'],

    [['headache', 'fatigue'],  'Migraine',        72.3, 'Avoid triggers, pain relief',          'Low'],

    [['chest pain'],           'Cardiac Issue',   45.0, 'Seek immediate medical attention',     'High'],

    [['sore throat'],          'Throat Infection',68.0, 'Warm fluids, see a doctor if it lasts', 'Low'],

    [['rash', 'itch'],         'Skin Allergy',    70.0, 'Antihistamine, avoid the trigger',     'Low'],

];

// SIDE NOTE: Reads the incoming JSON request body.
$in = body();

// SIDE NOTE: Extracts symptoms from the request.
$symptoms = trim($in['symptoms'] ?? '');

// SIDE NOTE: Returns an error if symptoms were not provided.
if ($symptoms === '') json_out(['status' => 'error', 'message' => 'Symptoms required'], 400);

// SIDE NOTE: Converts symptoms to lowercase for case-insensitive matching.
$text = strtolower($symptoms);

$predictions = [];

// SIDE NOTE: Checks each rule to find matching symptoms.
foreach ($RULES as [$words, $disease, $confidence, $advice, $severity]) {

    // SIDE NOTE: Checks whether ALL required keywords exist in the entered symptoms.
    if (count(array_filter($words, fn($w) => str_contains($text, $w))) === count($words)) {

        // SIDE NOTE: Adds the matched disease and its information to the predictions array.
        $predictions[] = [
            'disease' => $disease,
            'confidence' => $confidence,
            'suggestions' => $advice,
            'severity' => $severity
        ];

    }

}

// SIDE NOTE: Provides a default result if none of the defined rules match.
if (!$predictions) {

    $predictions[] = [
        'disease' => 'Common Cold',
        'confidence' => 65.0,
        'suggestions' => 'Rest, fluids, over-the-counter medication',
        'severity' => 'Low'
    ];

}

// SIDE NOTE: Determines which patient's record should receive the result.
// Patients use their own patient ID.
// Other roles can provide a Patient ID through the request.
$patientId = $user['role'] === 'patient' ? $user['patient_id'] : ($in['patient_id'] ?? null);

// SIDE NOTE: Saves results only if a valid patient ID is available.
if ($patientId) {

    // SIDE NOTE: Establishes the database connection.
    $db = db();

    // SIDE NOTE: Saves the submitted symptoms and severity in symptoms_input.
    $db->prepare('INSERT INTO symptoms_input (patient_id, symptoms, severity) VALUES (?, ?, ?)')
       ->execute([$patientId, $symptoms, $predictions[0]['severity']]);

    // SIDE NOTE: Gets the ID of the newly inserted symptom record.
    $symptomId = $db->lastInsertId();

    // SIDE NOTE: Prepares the query to save disease prediction information.
    $save = $db->prepare('INSERT INTO disease_predictions (patient_id, symptom_id, predicted_disease, confidence_score, suggestions, severity_level) VALUES (?, ?, ?, ?, ?, ?)');

    // SIDE NOTE: Saves every matching prediction in the database.
    foreach ($predictions as $p) {

        $save->execute([
            $patientId,
            $symptomId,
            $p['disease'],
            $p['confidence'],
            $p['suggestions'],
            $p['severity']
        ]);

    }

}

// SIDE NOTE: Returns the final prediction results to the frontend in JSON format.
json_out(['status' => 'success', 'predictions' => $predictions]);

?>