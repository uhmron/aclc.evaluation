<?php
require_once '../config.php';
requireAdmin();

// Get filter parameters
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'overall_rating';
$sort_order = isset($_GET['sort_order']) ? $_GET['sort_order'] : 'DESC';

// Build WHERE clause for filters
$where_clause = "WHERE 1=1";
if (!empty($department_filter)) {
    $where_clause .= " AND t.department = '" . $conn->real_escape_string($department_filter) . "'";
}
if (!empty($date_from)) {
    $where_clause .= " AND e.evaluation_date >= '" . $conn->real_escape_string($date_from) . "'";
}
if (!empty($date_to)) {
    $where_clause .= " AND e.evaluation_date <= '" . $conn->real_escape_string($date_to) . " 23:59:59'";
}

// Get distinct departments for filter
$departments = $conn->query("SELECT DISTINCT department FROM teachers WHERE department IS NOT NULL ORDER BY department");

// Get teacher performance by parts with filters
$teacher_performance = $conn->query("
    SELECT 
        t.id,
        t.name,
        t.department,
        t.email,
        COUNT(DISTINCT e.id) as evaluation_count,
        COALESCE(AVG(a.rating), 0) as overall_rating,
        (
            SELECT COALESCE(AVG(a2.rating), 0)
            FROM answers a2
            JOIN questions q2 ON a2.question_id = q2.id
            JOIN evaluations e2 ON a2.evaluation_id = e2.id
            WHERE e2.teacher_id = t.id AND q2.part_id = 1
            " . (!empty($date_from) ? " AND e2.evaluation_date >= '$date_from'" : "") . "
            " . (!empty($date_to) ? " AND e2.evaluation_date <= '$date_to 23:59:59'" : "") . "
        ) as part1_avg,
        (
            SELECT COALESCE(AVG(a2.rating), 0)
            FROM answers a2
            JOIN questions q2 ON a2.question_id = q2.id
            JOIN evaluations e2 ON a2.evaluation_id = e2.id
            WHERE e2.teacher_id = t.id AND q2.part_id = 2
            " . (!empty($date_from) ? " AND e2.evaluation_date >= '$date_from'" : "") . "
            " . (!empty($date_to) ? " AND e2.evaluation_date <= '$date_to 23:59:59'" : "") . "
        ) as part2_avg,
        (
            SELECT COALESCE(AVG(a2.rating), 0)
            FROM answers a2
            JOIN questions q2 ON a2.question_id = q2.id
            JOIN evaluations e2 ON a2.evaluation_id = e2.id
            WHERE e2.teacher_id = t.id AND q2.part_id = 3
            " . (!empty($date_from) ? " AND e2.evaluation_date >= '$date_from'" : "") . "
            " . (!empty($date_to) ? " AND e2.evaluation_date <= '$date_to 23:59:59'" : "") . "
        ) as part3_avg,
        (
            SELECT COALESCE(AVG(a2.rating), 0)
            FROM answers a2
            JOIN questions q2 ON a2.question_id = q2.id
            JOIN evaluations e2 ON a2.evaluation_id = e2.id
            WHERE e2.teacher_id = t.id AND q2.part_id = 4
            " . (!empty($date_from) ? " AND e2.evaluation_date >= '$date_from'" : "") . "
            " . (!empty($date_to) ? " AND e2.evaluation_date <= '$date_to 23:59:59'" : "") . "
        ) as part4_avg
    FROM teachers t
    LEFT JOIN evaluations e ON t.id = e.teacher_id
    LEFT JOIN answers a ON e.id = a.evaluation_id
    $where_clause
    GROUP BY t.id
    HAVING evaluation_count > 0
    ORDER BY $sort_by $sort_order
");

// Get outstanding teachers (overall rating >= 4.5)
$outstanding_teachers = $conn->query("
    SELECT 
        t.name,
        t.department,
        t.email,
        COUNT(DISTINCT e.id) as evaluation_count,
        COALESCE(AVG(a.rating), 0) as overall_rating
    FROM teachers t
    JOIN evaluations e ON t.id = e.teacher_id
    JOIN answers a ON e.id = a.evaluation_id
    $where_clause
    GROUP BY t.id
    HAVING overall_rating >= 4.5
    ORDER BY overall_rating DESC
");

// Get part-wise performance summary with filters
$part_performance = $conn->query("
    SELECT 
        p.id,
        p.part_number,
        p.part_name,
        COALESCE(AVG(a.rating), 0) as average_rating,
        COUNT(DISTINCT a.id) as response_count,
        COUNT(DISTINCT e.id) as evaluation_count,
        STDDEV(a.rating) as rating_stddev
    FROM question_parts p
    LEFT JOIN questions q ON p.id = q.part_id
    LEFT JOIN answers a ON q.id = a.question_id
    LEFT JOIN evaluations e ON a.evaluation_id = e.id
    " . (!empty($department_filter) ? " LEFT JOIN teachers t ON e.teacher_id = t.id" : "") . "
    WHERE 1=1
    " . (!empty($department_filter) ? " AND t.department = '$department_filter'" : "") . "
    " . (!empty($date_from) ? " AND e.evaluation_date >= '$date_from'" : "") . "
    " . (!empty($date_to) ? " AND e.evaluation_date <= '$date_to 23:59:59'" : "") . "
    GROUP BY p.id
    ORDER BY p.part_order
");

// Get top performing teacher per part
$top_per_part = [];
$parts_result = $conn->query("SELECT * FROM question_parts ORDER BY part_order");
while($part = $parts_result->fetch_assoc()) {
    $top = $conn->query("
        SELECT 
            t.name,
            t.department,
            COALESCE(AVG(a.rating), 0) as avg_rating,
            COUNT(DISTINCT e.id) as eval_count
        FROM teachers t
        JOIN evaluations e ON t.id = e.teacher_id
        JOIN answers a ON e.id = a.evaluation_id
        JOIN questions q ON a.question_id = q.id
        WHERE q.part_id = {$part['id']}
        " . (!empty($department_filter) ? " AND t.department = '$department_filter'" : "") . "
        " . (!empty($date_from) ? " AND e.evaluation_date >= '$date_from'" : "") . "
        " . (!empty($date_to) ? " AND e.evaluation_date <= '$date_to 23:59:59'" : "") . "
        GROUP BY t.id
        ORDER BY avg_rating DESC
        LIMIT 1
    ")->fetch_assoc();
    
    if ($top && $top['avg_rating'] > 0) {
        $top['part_name'] = $part['part_name'];
        $top_per_part[] = $top;
    }
}

// Get monthly trend data
$monthly_trend = $conn->query("
    SELECT 
        DATE_FORMAT(e.evaluation_date, '%Y-%m') as month,
        COUNT(DISTINCT e.id) as evaluation_count,
        COALESCE(AVG(a.rating), 0) as avg_rating,
        COUNT(DISTINCT e.teacher_id) as teachers_evaluated
    FROM evaluations e
    JOIN answers a ON e.id = a.evaluation_id
    " . (!empty($department_filter) ? " JOIN teachers t ON e.teacher_id = t.id" : "") . "
    WHERE 1=1
    " . (!empty($department_filter) ? " AND t.department = '$department_filter'" : "") . "
    " . (!empty($date_from) ? " AND e.evaluation_date >= '$date_from'" : "") . "
    " . (!empty($date_to) ? " AND e.evaluation_date <= '$date_to 23:59:59'" : "") . "
    GROUP BY DATE_FORMAT(e.evaluation_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 6
");

// Get rating distribution
$rating_distribution = $conn->query("
    SELECT 
        a.rating,
        COUNT(*) as count,
        COUNT(*) * 100.0 / SUM(COUNT(*)) OVER() as percentage
    FROM answers a
    JOIN evaluations e ON a.evaluation_id = e.id
    " . (!empty($department_filter) ? " JOIN teachers t ON e.teacher_id = t.id" : "") . "
    WHERE 1=1
    " . (!empty($department_filter) ? " AND t.department = '$department_filter'" : "") . "
    " . (!empty($date_from) ? " AND e.evaluation_date >= '$date_from'" : "") . "
    " . (!empty($date_to) ? " AND e.evaluation_date <= '$date_to 23:59:59'" : "") . "
    GROUP BY a.rating
    ORDER BY a.rating
");

// Calculate summary statistics
$stats = $conn->query("
    SELECT 
        COUNT(DISTINCT e.id) as total_evaluations,
        COUNT(DISTINCT e.teacher_id) as teachers_evaluated,
        COALESCE(AVG(a.rating), 0) as global_avg,
        COALESCE(MIN(a.rating), 0) as min_rating,
        COALESCE(MAX(a.rating), 0) as max_rating,
        COUNT(DISTINCT CASE WHEN a.rating >= 4.5 THEN e.teacher_id END) as outstanding_count
    FROM evaluations e
    JOIN answers a ON e.id = a.evaluation_id
    " . (!empty($department_filter) ? " JOIN teachers t ON e.teacher_id = t.id" : "") . "
    WHERE 1=1
    " . (!empty($department_filter) ? " AND t.department = '$department_filter'" : "") . "
    " . (!empty($date_from) ? " AND e.evaluation_date >= '$date_from'" : "") . "
    " . (!empty($date_to) ? " AND e.evaluation_date <= '$date_to 23:59:59'" : "") . "
")->fetch_assoc();

// Export functionality
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="teacher_evaluation_report_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Headers
    fputcsv($output, ['Teacher', 'Department', 'Email', 'Evaluations', 'Overall Rating', 
                      'Part 1 (Instructional)', 'Part 2 (Classroom)', 'Part 3 (Professional)', 
                      'Part 4 (Personal)', 'Status']);
    
    // Data
    $teacher_performance->data_seek(0);
    while($row = $teacher_performance->fetch_assoc()) {
        $overall = $row['overall_rating'];
        $status = $overall >= 4.5 ? 'Outstanding' : ($overall >= 4 ? 'Excellent' : ($overall >= 3 ? 'Good' : 'Needs Improvement'));
        
        fputcsv($output, [
            $row['name'],
            $row['department'],
            $row['email'],
            $row['evaluation_count'],
            number_format($overall, 2),
            number_format($row['part1_avg'], 2),
            number_format($row['part2_avg'], 2),
            number_format($row['part3_avg'], 2),
            number_format($row['part4_avg'], 2),
            $status
        ]);
    }
    
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics Dashboard - Teacher Evaluation System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --aclc-blue: #1F24AD;
            --aclc-red: #EC1F27;
        }
        
        .analytics-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
            margin-bottom: 20px;
            height: 100%;
        }
        .analytics-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        .rating-badge {
            font-size: 1.2rem;
            padding: 8px 15px;
            border-radius: 25px;
        }
        .outstanding {
            background: linear-gradient(135deg, var(--aclc-blue) 0%, var(--aclc-red) 100%);
            color: white;
        }
        .part-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 5px;
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
        }
        .filter-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .export-buttons {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
        }
        .export-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            transition: transform 0.3s;
        }
        .export-btn:hover {
            transform: scale(1.1);
        }
        .bg-bronze {
            background-color: #cd7f32;
            color: white;
        }
        .trend-up {
            color: #28a745;
            font-weight: bold;
        }
        .trend-down {
            color: #dc3545;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, var(--aclc-blue) 0%, #151980 100%)">
        <div class="container-fluid" style="margin-left:25px">
            <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
                <img src="../images/logo.png" alt="ACLC Logo" height="45" class="me-3">
                <div>
                    <span class="fw-bold fs-5">Analytics Dashboard</span>
                    <br>
                    <small class="text-white-50">Teacher Evaluation System</small>
                </div>
            </a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="bi bi-speedometer2"></i> Main Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Export Buttons -->
    <div class="export-buttons">
        <a href="?export=csv&<?php echo http_build_query($_GET); ?>" class="btn btn-success export-btn" title="Export to CSV">
            <i class="bi bi-file-earmark-spreadsheet fs-5"></i>
        </a>
        <button class="btn btn-primary export-btn" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer fs-5"></i>
        </button>
    </div>

    <div class="container-fluid mt-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-12 text-center" style="margin: 20px 0 30px 0">
                <h2 class="display-6 fw-bold" style="color: var(--aclc-blue)">
                    <i class="bi bi-graph-up-arrow me-2"></i>
                    Teacher Performance Analytics
                </h2>
                <p class="text-muted">Comprehensive analysis and insights from teacher evaluations</p>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Department</label>
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php while($dept = $departments->fetch_assoc()): ?>
                            <option value="<?php echo $dept['department']; ?>" 
                                <?php echo $department_filter == $dept['department'] ? 'selected' : ''; ?>>
                                <?php echo $dept['department']; ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="bi bi-funnel"></i> Apply Filters
                    </button>
                    <a href="analytics.php" class="btn btn-secondary">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </a>
                </div>
                <input type="hidden" name="sort_by" value="<?php echo $sort_by; ?>">
                <input type="hidden" name="sort_order" value="<?php echo $sort_order; ?>">
            </form>
        </div>

        <!-- Summary Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card analytics-card bg-primary text-white">
                    <div class="card-body">
                        <h6 class="text-white-50">Total Evaluations</h6>
                        <h2 class="mb-0"><?php echo $stats['total_evaluations']; ?></h2>
                        <small><?php echo $stats['teachers_evaluated']; ?> teachers evaluated</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card analytics-card bg-success text-white">
                    <div class="card-body">
                        <h6 class="text-white-50">Global Average</h6>
                        <h2 class="mb-0"><?php echo number_format($stats['global_avg'], 2); ?></h2>
                        <small>Out of 5.00</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card analytics-card bg-warning text-white">
                    <div class="card-body">
                        <h6 class="text-white-50">Rating Range</h6>
                        <h2 class="mb-0"><?php echo number_format($stats['min_rating'], 1); ?> - <?php echo number_format($stats['max_rating'], 1); ?></h2>
                        <small>Min to Max</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card analytics-card" style="background: linear-gradient(135deg, var(--aclc-blue), var(--aclc-red)); color: white;">
                    <div class="card-body">
                        <h6 class="text-white-50">Outstanding Teachers</h6>
                        <h2 class="mb-0"><?php echo $stats['outstanding_count']; ?></h2>
                        <small>Rating ≥ 4.5</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Outstanding Teachers Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card analytics-card outstanding">
                    <div class="card-body">
                        <h4 class="card-title text-white">
                            <i class="bi bi-trophy-fill"></i> Outstanding Teachers
                            <?php if(!empty($department_filter)): ?>
                                <small class="text-white-50"> - <?php echo $department_filter; ?></small>
                            <?php endif; ?>
                        </h4>
                        <?php if ($outstanding_teachers->num_rows > 0): ?>
                            <div class="row mt-4">
                                <?php while($outstanding = $outstanding_teachers->fetch_assoc()): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card bg-white h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-3">
                                                <div class="bg-success rounded-circle p-3 me-3">
                                                    <i class="bi bi-star-fill text-white"></i>
                                                </div>
                                                <div>
                                                    <h5 class="card-title mb-0" style="color:black;"><?php echo $outstanding['name']; ?></h5>
                                                    <small class="text-muted"><?php echo $outstanding['email']; ?></small>
                                                </div>
                                            </div>
                                            <p class="text-muted mb-2"><?php echo $outstanding['department']; ?></p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="badge bg-success fs-6">
                                                    <i class="bi bi-star-fill"></i> 
                                                    <?php echo number_format($outstanding['overall_rating'], 2); ?>
                                                </span>
                                                <small class="text-muted">
                                                    <i class="bi bi-people"></i> <?php echo $outstanding['evaluation_count']; ?> evaluations
                                                </small>
                                            </div>
                                            <div class="progress mt-2" style="height: 8px;">
                                                <div class="progress-bar bg-success" 
                                                     style="width: <?php echo ($outstanding['overall_rating']/5)*100; ?>%">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-white mt-3">
                                <i class="bi bi-info-circle"></i> 
                                No outstanding teachers found<?php echo !empty($department_filter) ? " in $department_filter" : ""; ?>.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card analytics-card">
                    <div class="card-header text-white" style="background-color: var(--aclc-blue)">
                        <h5 class="mb-0">
                            <i class="bi bi-bar-chart"></i> Part Performance Analysis
                            <small class="text-white-50">(Radar Chart)</small>
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="partPerformanceChart" style="height: 350px;"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card analytics-card">
                    <div class="card-header text-white" style="background-color: var(--aclc-red)">
                        <h5 class="mb-0">
                            <i class="bi bi-trophy"></i> Top Performers by Category
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if(!empty($top_per_part)): ?>
                            <?php foreach($top_per_part as $top): ?>
                            <div class="mb-3 p-3 border-bottom">
                                <h6 class="fw-bold" style="color: var(--aclc-blue)"><?php echo $top['part_name']; ?></h6>
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="fw-bold"><?php echo $top['name']; ?></span>
                                        <br>
                                        <small class="text-muted"><?php echo $top['department']; ?></small>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-success fs-6">
                                            <?php echo number_format($top['avg_rating'], 2); ?>
                                        </span>
                                        <br>
                                        <small class="text-muted"><?php echo $top['eval_count']; ?> evals</small>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">No data available</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Trend and Rating Distribution -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card analytics-card">
                    <div class="card-header text-white" style="background-color: var(--aclc-blue)">
                        <h5 class="mb-0">
                            <i class="bi bi-graph-up"></i> Monthly Trend
                            <small class="text-white-50">(Last 6 months)</small>
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="monthlyTrendChart" style="height: 300px;"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card analytics-card">
                    <div class="card-header text-white" style="background-color: var(--aclc-red)">
                        <h5 class="mb-0">
                            <i class="bi bi-pie-chart"></i> Rating Distribution
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="ratingDistributionChart" style="height: 300px;"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Teacher Performance Table -->
        <div class="card analytics-card">
            <div class="card-header text-white d-flex justify-content-between align-items-center" style="background-color: var(--aclc-blue)">
                <h5 class="mb-0">
                    <i class="bi bi-table"></i> Detailed Teacher Performance
                    <?php if(!empty($department_filter)): ?>
                        <small class="text-white-50"> - Filtered by: <?php echo $department_filter; ?></small>
                    <?php endif; ?>
                </h5>
                <div class="btn-group">
                    <button class="btn btn-sm btn-light" onclick="sortTable('name')">
                        <i class="bi bi-sort-alpha-down"></i> Name
                    </button>
                    <button class="btn btn-sm btn-light" onclick="sortTable('overall_rating')">
                        <i class="bi bi-sort-numeric-down"></i> Rating
                    </button>
                </div>
            </div>
            <div class="card-body" style="text-align: center">
                <div class="table-responsive">
                    <table class="table table-hover" id="teacherTable">
                        <thead class="table-dark">
                            <tr>
                                <th>Rank</th>
                                <th>Teacher</th>
                                <th>Department</th>
                                <th>Evaluations</th>
                                <th>Overall</th>
                                <th>Part 1</th>
                                <th>Part 2</th>
                                <th>Part 3</th>
                                <th>Part 4</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rank = 1;
                            while($teacher = $teacher_performance->fetch_assoc()): 
                                $overall = $teacher['overall_rating'] ?? 0;
                                $status = $overall >= 4.5 ? 'Outstanding' : ($overall >= 4 ? 'Excellent' : ($overall >= 3 ? 'Good' : 'Needs Improvement'));
                                $status_color = $overall >= 4.5 ? 'success' : ($overall >= 4 ? 'info' : ($overall >= 3 ? 'warning' : 'danger'));
                            ?>
                            <tr>
                                <td>
                                    <?php if($rank == 1): ?>
                                        <span class="badge bg-warning">🥇 1st</span>
                                    <?php elseif($rank == 2): ?>
                                        <span class="badge bg-secondary">🥈 2nd</span>
                                    <?php elseif($rank == 3): ?>
                                        <span class="badge bg-bronze">🥉 3rd</span>
                                    <?php else: ?>
                                        #<?php echo $rank; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo $teacher['name']; ?></strong>
                                    <br>
                                    <small class="text-muted"><?php echo $teacher['email']; ?></small>
                                </td>
                                <td><?php echo $teacher['department']; ?></td>
                                <td>
                                    <span class="badge bg-primary"><?php echo $teacher['evaluation_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $status_color; ?> fs-6">
                                        <?php echo number_format($overall, 2); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar bg-success" 
                                             style="width: <?php echo ($teacher['part1_avg']/5)*100; ?>%">
                                        </div>
                                    </div>
                                    <small><?php echo number_format($teacher['part1_avg'], 2); ?></small>
                                </td>
                                <td>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar bg-info" 
                                             style="width: <?php echo ($teacher['part2_avg']/5)*100; ?>%">
                                        </div>
                                    </div>
                                    <small><?php echo number_format($teacher['part2_avg'], 2); ?></small>
                                </td>
                                <td>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar bg-warning" 
                                             style="width: <?php echo ($teacher['part3_avg']/5)*100; ?>%">
                                        </div>
                                    </div>
                                    <small><?php echo number_format($teacher['part3_avg'], 2); ?></small>
                                </td>
                                <td>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar bg-danger" 
                                             style="width: <?php echo ($teacher['part4_avg']/5)*100; ?>%">
                                        </div>
                                    </div>
                                    <small><?php echo number_format($teacher['part4_avg'], 2); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $status_color; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php 
                            $rank++;
                            endwhile; 
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Part Performance Chart (Radar)
        const partCtx = document.getElementById('partPerformanceChart').getContext('2d');
        new Chart(partCtx, {
            type: 'radar',
            data: {
                labels: <?php 
                    $part_performance->data_seek(0);
                    $labels = [];
                    $values = [];
                    while($part = $part_performance->fetch_assoc()) {
                        $labels[] = 'Part ' . $part['part_number'] . ': ' . $part['part_name'];
                        $values[] = $part['average_rating'];
                    }
                    echo json_encode($labels);
                ?>,
                datasets: [{
                    label: 'Average Rating by Part',
                    data: <?php echo json_encode($values); ?>,
                    backgroundColor: 'rgba(31, 36, 173, 0.2)',
                    borderColor: '#1F24AD',
                    borderWidth: 2,
                    pointBackgroundColor: '#1F24AD',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: '#1F24AD'
                }]
            },
            options: {
                scales: {
                    r: {
                        beginAtZero: true,
                        max: 5,
                        ticks: {
                            stepSize: 1,
                            callback: function(value) {
                                return value.toFixed(1);
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `Rating: ${context.raw.toFixed(2)} / 5.00`;
                            }
                        }
                    }
                }
            }
        });

        // Monthly Trend Chart
        const trendCtx = document.getElementById('monthlyTrendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: <?php 
                    $months = [];
                    $ratings = [];
                    $counts = [];
                    $monthly_trend->data_seek(0);
                    while($trend = $monthly_trend->fetch_assoc()) {
                        $months[] = date('M Y', strtotime($trend['month'] . '-01'));
                        $ratings[] = $trend['avg_rating'];
                        $counts[] = $trend['evaluation_count'];
                    }
                    echo json_encode($months);
                ?>,
                datasets: [
                    {
                        label: 'Average Rating',
                        data: <?php echo json_encode($ratings); ?>,
                        borderColor: '#1F24AD',
                        backgroundColor: 'rgba(31, 36, 173, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Evaluation Count',
                        data: <?php echo json_encode($counts); ?>,
                        borderColor: '#EC1F27',
                        backgroundColor: 'rgba(236, 31, 39, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                if (context.dataset.label === 'Average Rating') {
                                    label += context.raw.toFixed(2) + ' / 5.00';
                                } else {
                                    label += context.raw + ' evaluations';
                                }
                                return label;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        min: 0,
                        max: 5,
                        title: {
                            display: true,
                            text: 'Average Rating'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: {
                            drawOnChartArea: false,
                        },
                        title: {
                            display: true,
                            text: 'Evaluation Count'
                        }
                    }
                }
            }
        });

        // Rating Distribution Chart
        const distCtx = document.getElementById('ratingDistributionChart').getContext('2d');
        new Chart(distCtx, {
            type: 'bar',
            data: {
                labels: <?php 
                    $ratings = [];
                    $percentages = [];
                    $rating_distribution->data_seek(0);
                    while($dist = $rating_distribution->fetch_assoc()) {
                        $ratings[] = $dist['rating'] . ' Star' . ($dist['rating'] > 1 ? 's' : '');
                        $percentages[] = $dist['percentage'];
                    }
                    echo json_encode($ratings);
                ?>,
                datasets: [{
                    label: 'Percentage of Ratings',
                    data: <?php echo json_encode($percentages); ?>,
                    backgroundColor: [
                        'rgba(220, 53, 69, 0.8)',
                        'rgba(255, 193, 7, 0.8)',
                        'rgba(23, 162, 184, 0.8)',
                        'rgba(40, 167, 69, 0.8)',
                        'rgba(31, 36, 173, 0.8)'
                    ],
                    borderColor: [
                        '#dc3545',
                        '#ffc107',
                        '#17a2b8',
                        '#28a745',
                        '#1F24AD'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.raw.toFixed(1)}% of all ratings`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        title: {
                            display: true,
                            text: 'Percentage (%)'
                        }
                    }
                }
            }
        });

        // Part Summary Chart (Doughnut)
        const summaryCtx = document.getElementById('partSummaryChart').getContext('2d');
        new Chart(summaryCtx, {
            type: 'doughnut',
            data: {
                labels: <?php 
                    $part_performance->data_seek(0);
                    $labels = [];
                    $values = [];
                    while($part = $part_performance->fetch_assoc()) {
                        $labels[] = 'Part ' . $part['part_number'] . ': ' . $part['part_name'];
                        $values[] = $part['average_rating'];
                    }
                    echo json_encode($labels);
                ?>,
                datasets: [{
                    data: <?php echo json_encode($values); ?>,
                    backgroundColor: [
                        'rgba(31, 36, 173, 0.8)',
                        'rgba(236, 31, 39, 0.8)',
                        'rgba(255, 193, 7, 0.8)',
                        'rgba(40, 167, 69, 0.8)'
                    ],
                    borderColor: [
                        '#1F24AD',
                        '#EC1F27',
                        '#ffc107',
                        '#28a745'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 15
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.label}: ${context.raw.toFixed(2)} / 5.00`;
                            }
                        }
                    }
                }
            }
        });

        // Sort table function
        function sortTable(column) {
            const url = new URL(window.location.href);
            url.searchParams.set('sort_by', column);
            url.searchParams.set('sort_order', url.searchParams.get('sort_order') === 'ASC' ? 'DESC' : 'ASC');
            window.location.href = url.toString();
        }

        // View teacher details
        function viewTeacherDetails(teacherId) {
            // Implement teacher details view
            window.location.href = `teacher_details.php?id=${teacherId}`;
        }

        // Auto-refresh data every 5 minutes
        setTimeout(function() {
            location.reload();
        }, 300000);

        // Print functionality
        document.querySelector('.export-btn[onclick="window.print()"]').addEventListener('click', function() {
            window.print();
        });
    </script>
</body>
</html>