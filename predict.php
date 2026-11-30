<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function ai_db(): PDO {
    return new PDO(
        'mysql:host=localhost;dbname=medilink;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

if (empty($_SESSION['user'])) respond(['error' => 'Please log in first'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['error' => 'POST requests only'], 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$text  = trim($input['symptoms'] ?? '');
if ($text === '') respond(['error' => 'Please enter symptoms'], 422);
$text  = mb_substr($text, 0, 1000);
$lower = mb_strtolower($text);

$knowledge = [
    ['disease' => 'Common Cold', 'severity' => 'Low',
     'keywords' => ['cold', 'runny nose', 'sneezing', 'sore throat', 'cough', 'blocked nose'],
     'suggestions' => 'Rest, drink plenty of fluids and monitor symptoms. See a doctor if they last more than a week.'],
    ['disease' => 'Influenza (Flu)', 'severity' => 'Medium',
     'keywords' => ['fever', 'body ache', 'chills', 'fatigue', 'cough', 'headache', 'sore throat'],
     'suggestions' => 'Rest and stay hydrated. Consult a doctor if fever is high or lasts more than 3 days.'],
    ['disease' => 'Dengue', 'severity' => 'High',
     'keywords' => ['high fever', 'fever', 'rash', 'joint pain', 'pain behind eyes', 'headache', 'vomiting', 'body ache'],
     'suggestions' => 'Visit a doctor soon for a blood test. Drink plenty of fluids and avoid self-medicating with painkillers.'],
    ['disease' => 'Typhoid', 'severity' => 'High',
     'keywords' => ['prolonged fever', 'fever', 'abdominal pain', 'stomach pain', 'weakness', 'constipation', 'diarrhea', 'headache'],
     'suggestions' => 'See a doctor for a blood test. Drink only safe water and eat clean, cooked food.'],
    ['disease' => 'Gastroenteritis', 'severity' => 'Medium',
     'keywords' => ['diarrhea', 'vomiting', 'nausea', 'stomach pain', 'abdominal pain', 'loose motion'],
     'suggestions' => 'Drink oral rehydration solution and fluids. See a doctor if there is blood in stool or signs of dehydration.'],
    ['disease' => 'Migraine', 'severity' => 'Medium',
     'keywords' => ['headache', 'migraine', 'light sensitivity', 'nausea', 'blurred vision', 'throbbing'],
     'suggestions' => 'Rest in a quiet, dark room and stay hydrated. See a doctor if headaches are frequent.'],
    ['disease' => 'Pneumonia', 'severity' => 'High',
     'keywords' => ['cough', 'fever', 'chest pain', 'shortness of breath', 'phlegm', 'difficulty breathing', 'chills'],
     'suggestions' => 'Consult a doctor promptly. A chest examination or X-ray may be needed.'],
    ['disease' => 'Asthma', 'severity' => 'Medium',
     'keywords' => ['wheezing', 'shortness of breath', 'chest tightness', 'cough', 'breathing difficulty'],
     'suggestions' => 'Avoid dust and smoke. Consult a doctor for proper breathing tests and an action plan.'],
    ['disease' => 'Urinary Tract Infection', 'severity' => 'Medium',
     'keywords' => ['burning urination', 'frequent urination', 'painful urination', 'lower abdominal pain', 'fever'],
     'suggestions' => 'Drink plenty of water and see a doctor for a urine test.'],
    ['disease' => 'Hypertension', 'severity' => 'Medium',
     'keywords' => ['high blood pressure', 'headache', 'dizziness', 'blurred vision', 'chest pain', 'nosebleed'],
     'suggestions' => 'Get your blood pressure measured and reduce salt intake. A doctor should review you.'],
    ['disease' => 'Diabetes (possible)', 'severity' => 'Medium',
     'keywords' => ['frequent urination', 'excessive thirst', 'weight loss', 'fatigue', 'blurred vision', 'slow healing'],
     'suggestions' => 'A blood sugar test is recommended. Please consult a doctor.'],
    ['disease' => 'Allergic Reaction', 'severity' => 'Low',
     'keywords' => ['itching', 'rash', 'sneezing', 'watery eyes', 'hives', 'swelling'],
     'suggestions' => 'Avoid the suspected trigger. See a doctor if swelling or breathing trouble appears.'],
];

$redFlags = ['chest pain', 'difficulty breathing', 'shortness of breath', 'unconscious',
             'seizure', 'severe bleeding', 'cannot breathe', 'fainting'];

$found = [];
foreach ($knowledge as $item) {
    $matched = 0;
    foreach ($item['keywords'] as $kw) {
        if (mb_strpos($lower, $kw) !== false) $matched++;
    }
    if ($matched > 0) {
        $confidence = min(95, 25 + (int) round(70 * $matched / count($item['keywords'])));
        $found[] = [
            'disease'     => $item['disease'],
            'confidence'  => $confidence,
            'severity'    => $item['severity'],
            'suggestions' => $item['suggestions'],
        ];
    }
}

usort($found, fn($a, $b) => $b['confidence'] <=> $a['confidence']);
$found = array_slice($found, 0, 3);

if (!$found) {
    $found[] = [
        'disease'     => 'General check-up advised',
        'confidence'  => 30,
        'severity'    => 'Low',
        'suggestions' => 'The symptoms did not match a known pattern. Please describe them in more detail or consult a doctor.',
    ];
}

foreach ($redFlags as $flag) {
    if (mb_strpos($lower, $flag) !== false) {
        array_unshift($found, [
            'disease'     => 'Emergency warning signs',
            'confidence'  => 90,
            'severity'    => 'Critical',
            'suggestions' => 'These symptoms can be serious. Seek emergency medical care immediately.',
        ]);
        $found = array_slice($found, 0, 3);
        break;
    }
}

$rank = ['Low' => 1, 'Medium' => 2, 'High' => 3, 'Critical' => 4];
$topSeverity = 'Low';
foreach ($found as $p) {
    if ($rank[$p['severity']] > $rank[$topSeverity]) $topSeverity = $p['severity'];
}
$inputSeverity = $topSeverity === 'Critical' ? 'High' : $topSeverity;

$days = 1;
if (preg_match('/(\d+)\s*(day|days)/i', $text, $m)) $days = (int) $m[1];

$role = $_SESSION['user']['role'] ?? '';
$saved = false;

try {
    $pdo = ai_db();
    $patientId = null;

    if ($role === 'patient') {
        $uid = $_SESSION['user']['user_id'] ?? $_SESSION['user']['id'] ?? null;
        if ($uid) {
            $q = $pdo->prepare('SELECT patient_id FROM patients WHERE user_id = ?');
            $q->execute([$uid]);
            $patientId = $q->fetchColumn() ?: null;
        }
    } else {
        $patientId = ($input['patient_id'] ?? '') !== '' ? (int) $input['patient_id'] : null;
    }

    if ($patientId) {
        $pdo->beginTransaction();

        $pdo->prepare(
            'INSERT INTO symptoms_input (patient_id, symptoms, severity, duration_days) VALUES (?, ?, ?, ?)'
        )->execute([$patientId, $text, $inputSeverity, $days]);
        $symptomId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO disease_predictions
             (patient_id, symptom_id, predicted_disease, confidence_score, severity_level, suggestions)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($found as $p) {
            $stmt->execute([$patientId, $symptomId, $p['disease'], $p['confidence'], $p['severity'], $p['suggestions']]);
        }

        $pdo->commit();
        $saved = true;
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('predict.php save failed: ' . $e->getMessage());
}

respond(['predictions' => $found, 'saved' => $saved]);