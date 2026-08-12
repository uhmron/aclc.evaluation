<?php

declare(strict_types=1);

function handleStats(PDO $pdo, array $params, ?array $user): void
{
    $department = $params['department'] ?? null;
    
    $stats = [];

    // Student number stats
    $studentWhere = "";
    if ($department) {
        $studentWhere = "WHERE department = " . $pdo->quote($department);
    } elseif ($user && ($user['role'] ?? '') === 'college_admin') {
        $studentWhere = "WHERE department = 'college'";
    } elseif ($user && ($user['role'] ?? '') === 'shs_admin') {
        $studentWhere = "WHERE department = 'shs'";
    }
    $studentWhere .= $studentWhere === "" ? "WHERE deleted_at IS NULL" : " AND deleted_at IS NULL";
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM student_numbers {$studentWhere}");
    $stats['students']['total'] = (int)$stmt->fetchColumn();
    
    // Teacher stats
    $teacherWhere = "";
    if ($department) {
        $teacherWhere = "WHERE department = " . $pdo->quote($department);
    }
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM teachers {$teacherWhere}");
    $stats['teachers']['total'] = (int)$stmt->fetchColumn();
    
    // Subject stats
    $subjectWhere = "";
    if ($department) {
        $subjectWhere = "WHERE department = " . $pdo->quote($department);
    }
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM subjects {$subjectWhere}");
    $stats['subjects']['total'] = (int)$stmt->fetchColumn();
    
    // Evaluation stats
    $evalWhere = "";
    if ($department) {
        $evalWhere = "WHERE department = " . $pdo->quote($department);
    }
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM evaluations {$evalWhere}");
    $stats['evaluations']['total'] = (int)$stmt->fetchColumn();
    
    // Average rating
    $stmt = $pdo->query("
        SELECT AVG(a.rating) as avg_rating
        FROM answers a
        JOIN evaluations e ON a.evaluation_id = e.id
        " . ($department ? "WHERE e.department = " . $pdo->quote($department) : "")
    );
    $stats['evaluations']['average_rating'] = round($stmt->fetchColumn() ?? 0, 2);
    
    // Rating distribution
    $distSql = "
        SELECT a.rating, COUNT(*) as count
        FROM answers a
        JOIN evaluations e ON a.evaluation_id = e.id
        " . ($department ? "WHERE e.department = " . $pdo->quote($department) : "") . "
        GROUP BY a.rating
        ORDER BY a.rating
    ";
    $stmt = $pdo->query($distSql);
    $stats['evaluations']['rating_distribution'] = $stmt->fetchAll();
    
    // Top teachers
    $topSql = "
        SELECT t.id, t.name, t.department, AVG(a.rating) as avg_rating, COUNT(DISTINCT e.id) as review_count
        FROM teachers t
        JOIN evaluations e ON t.id = e.teacher_id
        JOIN answers a ON e.id = a.evaluation_id
        " . ($department ? "WHERE t.department = " . $pdo->quote($department) : "") . "
        GROUP BY t.id
        ORDER BY avg_rating DESC
        LIMIT 10
    ";
    $stmt = $pdo->query($topSql);
    $stats['teachers']['top_rated'] = $stmt->fetchAll();
    
    // Recent evaluations
    $recentSql = "
        SELECT DATE(e.evaluation_date) as date, COUNT(*) as count
        FROM evaluations e
        " . ($department ? "WHERE e.department = " . $pdo->quote($department) : "") . "
        GROUP BY DATE(e.evaluation_date)
        ORDER BY date DESC
        LIMIT 30
    ";
    $stmt = $pdo->query($recentSql);
    $stats['evaluations']['recent_activity'] = $stmt->fetchAll();
    
    // Department breakdown
    $stmt = $pdo->query("
        SELECT 
            department,
            COUNT(*) as teacher_count,
            (SELECT COUNT(*) FROM subjects WHERE department = t.department) as subject_count
        FROM teachers t
        WHERE department IS NOT NULL
        GROUP BY department
    ");
    $stats['departments'] = $stmt->fetchAll();
    
    respondOk($stats);
}
