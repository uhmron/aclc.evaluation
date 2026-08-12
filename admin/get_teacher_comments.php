<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

function maskStudentNumber(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }

    return substr($studentNumber, 0, 3) . str_repeat('*', max(0, strlen($studentNumber) - 3));
}

if (!$conn) {
    echo json_encode([
        'success' => false, 
        'message' => 'Database connection failed'
    ]);
    exit;
}

if (!isset($_GET['teacher_id']) && !isset($_GET['id'])) {
    echo json_encode([
        'success' => false, 
        'message' => 'No teacher ID provided'
    ]);
    exit;
}

$teacher_id = isset($_GET['teacher_id']) ? intval($_GET['teacher_id']) : intval($_GET['id']);

if ($teacher_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid teacher ID'
    ]);
    exit;
}

// Get current admin role for filtering
$current_admin_id = getCurrentAdminId();
$admin_query = $conn->query("SELECT role FROM admin_users WHERE id = $current_admin_id");
$admin_info = $admin_query->fetch_assoc();
$admin_role = $admin_info['role'] ?? 'college_admin';

// Build department filter based on admin role (using evaluations.department column)
if ($admin_role === 'college_admin') {
    $department_filter = "LOWER(e.department) = 'college'";
    $dept_display = "College";
} elseif ($admin_role === 'shs_admin') {
    $department_filter = "LOWER(e.department) = 'shs'";
    $dept_display = "SHS";
} else {
    $department_filter = "1=1";
    $dept_display = "All";
}

// Verify teacher exists
$teacher_check_query = "SELECT id, name, department, email FROM teachers WHERE id = ?";
$stmt = $conn->prepare($teacher_check_query);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$teacher_result = $stmt->get_result();

if ($teacher_result->num_rows == 0) {
    echo json_encode([
        'success' => false, 
        'message' => 'Teacher not found'
    ]);
    exit;
}
$teacher = $teacher_result->fetch_assoc();

$date_from = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : '';

$date_condition = "";
$params = [];
$types = "i";

if ($date_from && $date_to) {
    $date_condition = " AND DATE(e.evaluation_date) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $types .= "ss";
} elseif ($date_from) {
    $date_condition = " AND DATE(e.evaluation_date) >= ?";
    $params[] = $date_from;
    $types .= "s";
} elseif ($date_to) {
    $date_condition = " AND DATE(e.evaluation_date) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

// Get evaluations from evaluations table with department filtering.
// Include rows even when no written comment was provided so ratings remain visible.
$comments_query = "
    SELECT 
        e.id as evaluation_id,
        e.evaluation_date,
        e.evaluator_name,
        e.student_number,
        e.comments as comment_text,
        s.subject_name,
        s.subject_code,
        e.department
    FROM evaluations e
    LEFT JOIN subjects s ON e.subject_id = s.id
    WHERE e.teacher_id = ? 
        AND $department_filter
        $date_condition
    ORDER BY e.evaluation_date DESC, e.id DESC
";

$stmt = $conn->prepare($comments_query);

if (!empty($params)) {
    $stmt->bind_param($types, $teacher_id, ...$params);
} else {
    $stmt->bind_param("i", $teacher_id);
}

$stmt->execute();
$comments_result = $stmt->get_result();

$comments = [];
$total_rating_sum = 0;
$total_ratings_count = 0;

while ($row = $comments_result->fetch_assoc()) {
    $comments[] = [
        'evaluation_id' => $row['evaluation_id'],
        'evaluation_date' => $row['evaluation_date'],
        'evaluator_name' => strtolower((string)($row['evaluator_name'] ?? '')) === 'anonymous' ? '' : (string)($row['evaluator_name'] ?? ''),
        'student_number' => maskStudentNumber($row['student_number'] ?? ''),
        'comment_text' => (string)($row['comment_text'] ?? ''),
        'rating' => null,
        'subject_name' => $row['subject_name'],
        'subject_code' => $row['subject_code'],
        'question_text' => null,
        'part_name' => null,
        'part_number' => null
    ];
}

// Get answers (ratings) for each evaluation
if (count($comments) > 0) {
    $evaluation_ids = array_column($comments, 'evaluation_id');
    $placeholders = implode(',', array_fill(0, count($evaluation_ids), '?'));
    $types = str_repeat('i', count($evaluation_ids));
    
    $answers_query = "
        SELECT 
            a.evaluation_id,
            a.rating,
            a.comment as answer_comment,
            q.question_text,
            q.id as question_id,
            p.part_name,
            p.part_number,
            p.part_order
        FROM answers a
        LEFT JOIN questions q ON a.question_id = q.id
        LEFT JOIN question_parts p ON q.part_id = p.id
        WHERE a.evaluation_id IN ($placeholders)
        ORDER BY p.part_order, q.question_order
    ";
    
    $stmt = $conn->prepare($answers_query);
    $stmt->bind_param($types, ...$evaluation_ids);
    $stmt->execute();
    $answers_result = $stmt->get_result();
    
    // Group answers by evaluation_id
    $answers_by_evaluation = [];
    while ($row = $answers_result->fetch_assoc()) {
        $eval_id = $row['evaluation_id'];
        if (!isset($answers_by_evaluation[$eval_id])) {
            $answers_by_evaluation[$eval_id] = [];
        }
        $answers_by_evaluation[$eval_id][] = [
            'rating' => $row['rating'],
            'answer_comment' => $row['answer_comment'],
            'question_text' => $row['question_text'],
            'question_id' => $row['question_id'],
            'part_name' => $row['part_name'],
            'part_number' => $row['part_number']
        ];
    }
    
    // Calculate average rating for each evaluation
    foreach ($comments as &$comment) {
        $eval_id = $comment['evaluation_id'];
        if (isset($answers_by_evaluation[$eval_id])) {
            $ratings = array_column($answers_by_evaluation[$eval_id], 'rating');
            $ratings = array_filter($ratings, function($r) { return $r !== null; });
            
            if (count($ratings) > 0) {
                $avg_rating = array_sum($ratings) / count($ratings);
                $comment['rating'] = round($avg_rating, 2);
                $total_rating_sum += $avg_rating;
                $total_ratings_count++;
            } else {
                $comment['rating'] = null;
            }
            $comment['answers'] = $answers_by_evaluation[$eval_id];
        } else {
            $comment['rating'] = null;
            $comment['answers'] = [];
        }
    }
}

$avg_rating = $total_ratings_count > 0 ? $total_rating_sum / $total_ratings_count : 0;

// Get rating distribution
$rating_distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
foreach ($comments as $comment) {
    if ($comment['rating'] !== null) {
        $rounded_rating = round($comment['rating']);
        if ($rounded_rating >= 1 && $rounded_rating <= 5) {
            $rating_distribution[$rounded_rating]++;
        }
    }
}

// Get subject breakdown
$subject_query = "
    SELECT 
        s.id,
        s.subject_name,
        s.subject_code,
        COUNT(DISTINCT e.id) as evaluation_count,
        COALESCE(AVG(a.rating), 0) as avg_rating
    FROM teacher_subjects ts
    INNER JOIN subjects s ON ts.subject_id = s.id
    LEFT JOIN evaluations e ON e.subject_id = s.id AND e.teacher_id = ? $date_condition
    LEFT JOIN answers a ON e.id = a.evaluation_id
    WHERE ts.teacher_id = ? 
        AND s.is_active = 1
    GROUP BY s.id
    ORDER BY s.subject_name
";

$stmt = $conn->prepare($subject_query);

if (!$stmt) {
    $subject_breakdown = [];
} else {
    $subject_types = "ii";
    $subject_params = [$teacher_id, $teacher_id];
    
    if (!empty($params)) {
        $subject_types = "i" . str_repeat("s", count($params)) . "i";
        $subject_params = [$teacher_id, ...$params, $teacher_id];
    }
    
    $stmt->bind_param($subject_types, ...$subject_params);
    $stmt->execute();
    $subject_result = $stmt->get_result();
    
    $subject_breakdown = [];
    while ($row = $subject_result->fetch_assoc()) {
        $subject_breakdown[] = [
            'subject_name' => htmlspecialchars($row['subject_name']),
            'subject_code' => htmlspecialchars($row['subject_code']),
            'evaluation_count' => $row['evaluation_count'],
            'avg_rating' => number_format($row['avg_rating'], 2)
        ];
    }
}

if ($avg_rating >= 4.5) {
    $rating_class = 'success';
} elseif ($avg_rating >= 3.5) {
    $rating_class = 'info';
} elseif ($avg_rating >= 2.5) {
    $rating_class = 'warning';
} else {
    $rating_class = 'danger';
}

echo json_encode([
    'success' => true,
    'teacher_id' => $teacher_id,
    'name' => htmlspecialchars($teacher['name']),
    'department' => htmlspecialchars($teacher['department']),
    'email' => htmlspecialchars($teacher['email']),
    'avg_rating' => number_format($avg_rating, 2),
    'rating_class' => $rating_class,
    'comments' => $comments,
    'rating_distribution' => $rating_distribution,
    'subject_breakdown' => $subject_breakdown,
    'total_comments' => count($comments),
    'total_evaluations' => count($comments),
    'date_from' => $date_from,
    'date_to' => $date_to,
    'admin_role' => $admin_role,
    'department_filtered' => $dept_display
]);

$conn->close();
?>
