
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$message = "";
$message_type = "";

$selected_month = date("Y-m");
$categories = [
    "Food", "Transport", "Accommodation", "Education",
    "Shopping", "Entertainment", "Health", "Communication", "Other"
];

// Save budget
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $category = trim($_POST['category'] ?? "");
    $amount = $_POST['amount'] ?? "";
    $budget_month = $_POST['budget_month'] ?? "";

    if (
        !in_array($category, $categories, true) ||
        !is_numeric($amount) ||
        (float)$amount <= 0 ||
        !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $budget_month)
    ) {
        $message = "Please enter valid budget information.";
        $message_type = "error";

    } else {
        $month_date = $budget_month . "-01";

        // Check whether this category already has a budget for this month
        $check = $conn->prepare(
            "SELECT id FROM budgets
             WHERE student_id = ? AND category = ? AND budget_month = ?"
        );

        if ($check) {
            $check->bind_param("iss", $student_id, $category, $month_date);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                // Update existing budget
                $stmt = $conn->prepare(
                    "UPDATE budgets SET amount = ?
                     WHERE id = ? AND student_id = ?"
                );

                if ($stmt) {
                    $amount = (float)$amount;

                    $stmt->bind_param(
                        "dii",
                        $amount,
                        $existing['id'],
                        $student_id
                    );
                }

            } else {
                // Add new budget
                $stmt = $conn->prepare(
                    "INSERT INTO budgets
                     (student_id, category, amount, budget_month)
                     VALUES (?, ?, ?, ?)"
                );

                if ($stmt) {
                    $amount = (float)$amount;

                    $stmt->bind_param(
                        "isds",
                        $student_id,
                        $category,
                        $amount,
                        $month_date
                    );
                }
            }

            if (isset($stmt) && $stmt) {
                if ($stmt->execute()) {
                    $message = "Budget saved successfully!";
                    $message_type = "success";
                    $selected_month = $budget_month;
                } else {
                    $message = "Unable to save budget. Please try again.";
                    $message_type = "error";
                }

                $stmt->close();
            } else {
                $message = "Unable to process your request. Please try again.";
                $message_type = "error";
            }

        } else {
            $message = "Unable to check existing budgets. Please try again.";
            $message_type = "error";
        }
    }
}

// Select month to display
if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET['month'])) {
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['month'])) {
        $selected_month = $_GET['month'];
    }
}

$month_start = $selected_month . "-01";
$month_end = date("Y-m-t", strtotime($month_start));

// Get budgets and actual spending for each category
$stmt = $conn->prepare(
    "SELECT
        b.id,
        b.category,
        b.amount AS budget_amount,
        COALESCE(SUM(e.amount), 0) AS spent
     FROM budgets b
     LEFT JOIN expenses e
        ON e.student_id = b.student_id
        AND e.category = b.category
        AND e.expense_date BETWEEN ? AND ?
     WHERE b.student_id = ?
        AND b.budget_month = ?
     GROUP BY b.id, b.category, b.amount
     ORDER BY b.category ASC"
);

$budgets = [];
$total_budget = 0;
$total_spent = 0;

if ($stmt) {
    $stmt->bind_param(
        "ssis",
        $month_start,
        $month_end,
        $student_id,
        $month_start
    );

    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $budgets[] = $row;
        $total_budget += (float)$row['budget_amount'];
        $total_spent += (float)$row['spent'];
    }

    $stmt->close();
}

$remaining = $total_budget - $total_spent;

function money($amount) {
    return "KSh " . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PesaWise | Budgets</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #F4F7F5;
    color: #26352D;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 245px;
    background: #123F2C;
    color: white;
    padding: 28px 18px;
    position: fixed;
    height: 100vh;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin: 0 0 45px 10px;
}

.logo span {
    color: #D7B96D;
}

.menu-title {
    color: #AFC5B8;
    font-size: 11px;
    margin: 20px 12px 12px;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #E6EFE9;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 8px;
    margin-bottom: 8px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #26734D;
}

.sidebar a span {
    margin-right: 10px;
}

.main {
    margin-left: 245px;
    width: calc(100% - 245px);
    padding: 30px;
}

.header {
    margin-bottom: 28px;
}

.header h1 {
    font-size: 26px;
    margin-bottom: 8px;
}

.header p {
    color: #849087;
    font-size: 14px;
}

.summary-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.summary-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    border: 1px solid #E9EFEB;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.summary-card p {
    color: #849087;
    font-size: 13px;
    margin-bottom: 12px;
}

.summary-card h2 {
    color: #123F2C;
    font-size: 22px;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 13px;
    margin-bottom: 25px;
    border: 1px solid #E9EFEB;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.panel h3 {
    margin-bottom: 22px;
    font-size: 18px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.form-group label {
    font-size: 14px;
    font-weight: bold;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 13px;
    border: 1px solid #DCE5DE;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
    background: white;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #26734D;
}

button {
    background: #26734D;
    color: white;
    border: none;
    padding: 14px 25px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    margin-top: 22px;
}

button:hover {
    background: #123F2C;
}

.message {
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
}

.success {
    background: #E2F3E8;
    color: #1C633B;
}

.error {
    background: #FCE9E5;
    color: #A53D31;
}

.month-filter {
    display: flex;
    align-items: end;
    gap: 12px;
    margin-bottom: 22px;
}

.month-filter input {
    padding: 11px;
    border: 1px solid #DCE5DE;
    border-radius: 8px;
}

.month-filter button {
    margin: 0;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #EDF1EE;
    font-size: 14px;
}

th {
    color: #75847A;
    font-size: 13px;
    background: #F8FAF8;
}

.progress {
    height: 8px;
    background: #E8EEE9;
    border-radius: 20px;
    overflow: hidden;
    margin-top: 8px;
    min-width: 90px;
}

.progress-bar {
    height: 100%;
    background: #26734D;
    border-radius: 20px;
}

.over {
    color: #D45C4C;
    font-weight: bold;
}

.within {
    color: #26734D;
    font-weight: bold;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #849087;
}

.footer {
    text-align: center;
    color: #9AA59E;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 900px) {
    .summary-cards {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {
    .layout {
        display: block;
    }

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
        padding: 15px;
    }

    .logo {
        margin: 5px 8px 15px;
    }

    .menu-title {
        display: none;
    }

    .sidebar a {
        display: inline-block;
        padding: 9px;
        margin: 3px;
    }

    .main {
        margin-left: 0;
        width: 100%;
        padding: 18px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .panel {
        overflow-x: auto;
    }
}
</style>
</head>

<body>

<div class="layout">

<aside class="sidebar">
    <div class="logo">Pesa<span>Wise</span>.</div>

    <div class="menu-title">MAIN MENU</div>

    <a href="dashboard.php"><span>▦</span> Dashboard</a>
    <a href="income.php"><span>↗</span> Income</a>
    <a href="expenses.php"><span>↘</span> Expenses</a>
    <a href="budgets.php" class="active"><span>▤</span> Budgets</a>
    <a href="savings.php"><span>◈</span> Savings Goals</a>
    <a href="reports.php"><span>▥</span> Reports</a>

    <div class="menu-title">ACCOUNT</div>
    <a href="logout.php" class="logout-link"><span>⇥</span> Logout</a>
</aside>

<main class="main">

    <div class="header">
        <h1>Budget Management</h1>
        <p>Plan your spending and keep your finances under control.</p>
    </div>

    <section class="summary-cards">

        <div class="summary-card">
            <p>Total Planned Budget</p>
            <h2><?php echo money($total_budget); ?></h2>
        </div>

        <div class="summary-card">
            <p>Total Amount Spent</p>
            <h2><?php echo money($total_spent); ?></h2>
        </div>

        <div class="summary-card">
            <p>Remaining Budget</p>
            <h2><?php echo money($remaining); ?></h2>
        </div>

    </section>

    <section class="panel">

        <h3>+ Set a Monthly Budget</h3>

        <?php if ($message !== ""): ?>
            <div class="message <?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="budgets.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="category">Budget Category</label>

                    <select name="category" id="category" required>
                        <option value="">Select category</option>

                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo htmlspecialchars($category); ?>">
                                <?php echo htmlspecialchars($category); ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="amount">Budget Amount (KSh)</label>

                    <input
                        type="number"
                        name="amount"
                        id="amount"
                        min="0.01"
                        step="0.01"
                        placeholder="Enter your spending limit"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="budget_month">Budget Month</label>

                    <input
                        type="month"
                        name="budget_month"
                        id="budget_month"
                        value="<?php echo htmlspecialchars($selected_month); ?>"
                        required
                    >
                </div>

            </div>

            <button type="submit">Save Budget</button>

        </form>

    </section>

    <section class="panel">

        <h3>Budget Overview</h3>

        <form method="GET" action="budgets.php" class="month-filter">
            <div class="form-group">
                <label for="month">View Budget Month</label>
                <input
                    type="month"
                    name="month"
                    id="month"
                    value="<?php echo htmlspecialchars($selected_month); ?>"
                    required
                >
            </div>

            <button type="submit">View</button>
        </form>

        <?php if (count($budgets) > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Budget</th>
                        <th>Spent</th>
                        <th>Remaining</th>
                        <th>Progress</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($budgets as $budget): ?>

                    <?php
                    $budget_amount = (float)$budget['budget_amount'];
                    $spent = (float)$budget['spent'];
                    $difference = $budget_amount - $spent;

                    $percentage = $budget_amount > 0
                        ? min(100, ($spent / $budget_amount) * 100)
                        : 0;
                    ?>

                    <tr>
                        <td><?php echo htmlspecialchars($budget['category']); ?></td>

                        <td><?php echo money($budget_amount); ?></td>

                        <td><?php echo money($spent); ?></td>

                        <td class="<?php echo $difference < 0 ? 'over' : 'within'; ?>">
                            <?php echo money($difference); ?>
                        </td>

                        <td>
                            <?php echo round($percentage); ?>%
                            <div class="progress">
                                <div class="progress-bar"
                                     style="width: <?php echo $percentage; ?>%">
                                </div>
                            </div>
                        </td>

                        <td>
                            <?php if ($spent > $budget_amount): ?>
                                <span class="over">Over budget</span>
                            <?php else: ?>
                                <span class="within">Within budget</span>
                            <?php endif; ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

        <?php else: ?>

            <div class="empty">
                No budgets have been set for this month yet.
            </div>

        <?php endif; ?>

    </section>

    <div class="footer">
        © <?php echo date("Y"); ?> PesaWise Student Budget Tracker.
    </div>

</main>

</div>

<script src="script.js"></script>

</body>
</html>
