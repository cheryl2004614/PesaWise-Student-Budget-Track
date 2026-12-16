
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = (int)$_SESSION['student_id'];

$selected_month = date("Y-m");

if (
    isset($_GET['month']) &&
    preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['month'])
) {
    $selected_month = $_GET['month'];
}

$month_start = $selected_month . "-01";
$month_end = date("Y-m-t", strtotime($month_start));

function money($amount) {
    return "KSh " . number_format((float)$amount, 2);
}

// Initialize report values
$total_income = 0;
$total_expenses = 0;
$total_saved = 0;
$total_target = 0;
$categories = [];
$category_totals = [];
$transactions = [];

// Get monthly income
$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM income
     WHERE student_id = ?
     AND income_date BETWEEN ? AND ?"
);

if ($stmt) {
    $stmt->bind_param("iss", $student_id, $month_start, $month_end);
    $stmt->execute();

    $total_income = (float)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
}

// Get monthly expenses
$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM expenses
     WHERE student_id = ?
     AND expense_date BETWEEN ? AND ?"
);

if ($stmt) {
    $stmt->bind_param("iss", $student_id, $month_start, $month_end);
    $stmt->execute();

    $total_expenses = (float)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
}

$balance = $total_income - $total_expenses;

// Get savings contributions recorded in savings goals
$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(saved_amount), 0) AS total_saved,
            COALESCE(SUM(target_amount), 0) AS total_target
     FROM savings_goals
     WHERE student_id = ?"
);

if ($stmt) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();

    $savings = $stmt->get_result()->fetch_assoc();

    $total_saved = (float)$savings['total_saved'];
    $total_target = (float)$savings['total_target'];

    $stmt->close();
}

$savings_percentage = $total_target > 0
    ? min(100, ($total_saved / $total_target) * 100)
    : 0;

// Get spending by category
$stmt = $conn->prepare(
    "SELECT category, SUM(amount) AS total
     FROM expenses
     WHERE student_id = ?
     AND expense_date BETWEEN ? AND ?
     GROUP BY category
     ORDER BY total DESC"
);

if ($stmt) {
    $stmt->bind_param("iss", $student_id, $month_start, $month_end);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $categories[] = $row['category'];
        $category_totals[] = (float)$row['total'];
    }

    $stmt->close();
}

// Get monthly transactions
$stmt = $conn->prepare(
    "SELECT source AS description, amount, income_date AS transaction_date,
            'Income' AS type
     FROM income
     WHERE student_id = ? AND income_date BETWEEN ? AND ?

     UNION ALL

     SELECT description, amount, expense_date AS transaction_date,
            'Expense' AS type
     FROM expenses
     WHERE student_id = ? AND expense_date BETWEEN ? AND ?

     ORDER BY transaction_date DESC
     LIMIT 15"
);

if ($stmt) {
    $stmt->bind_param(
        "ississ",
        $student_id, $month_start, $month_end,
        $student_id, $month_start, $month_end
    );

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }

    $stmt->close();
}

$month_label = date("F Y", strtotime($month_start));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PesaWise | Reports</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
    margin-bottom: 25px;
}

.header h1 {
    font-size: 26px;
    margin-bottom: 8px;
}

.header p {
    color: #849087;
    font-size: 14px;
}

.filter-panel,
.panel {
    background: white;
    padding: 23px;
    border-radius: 13px;
    margin-bottom: 22px;
    border: 1px solid #E9EFEB;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.filter-form {
    display: flex;
    align-items: end;
    gap: 15px;
    flex-wrap: wrap;
}

.filter-form label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

.filter-form input {
    padding: 12px;
    border: 1px solid #DCE5DE;
    border-radius: 8px;
}

button {
    background: #26734D;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    background: #123F2C;
}

.summary-cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 22px;
}

.summary-card {
    background: white;
    padding: 21px;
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
    font-size: 20px;
    overflow-wrap: anywhere;
}

.charts-grid {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 20px;
    margin-bottom: 22px;
}

.panel h3 {
    font-size: 17px;
    margin-bottom: 20px;
}

.chart-container {
    height: 280px;
    position: relative;
}

.empty {
    text-align: center;
    color: #89958D;
    padding: 60px 10px;
    font-size: 14px;
}

.savings-info {
    background: #F0F6F1;
    padding: 17px;
    border-radius: 9px;
    margin-top: 20px;
}

.savings-info p {
    color: #718077;
    font-size: 13px;
    margin-bottom: 9px;
}

.savings-info strong {
    color: #123F2C;
    font-size: 20px;
}

.progress {
    height: 10px;
    background: #E8EEE9;
    border-radius: 20px;
    overflow: hidden;
    margin: 13px 0;
}

.progress-bar {
    height: 100%;
    background: #26734D;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #EDF1EE;
    font-size: 14px;
}

th {
    color: #75847A;
    font-size: 13px;
    background: #F8FAF8;
}

.positive {
    color: #26734D;
    font-weight: bold;
}

.negative {
    color: #D45C4C;
    font-weight: bold;
}

.footer {
    text-align: center;
    color: #9AA59E;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 1100px) {
    .summary-cards {
        grid-template-columns: repeat(2, 1fr);
    }

    .charts-grid {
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

    .summary-cards {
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
    <a href="budgets.php"><span>▤</span> Budgets</a>
    <a href="savings.php"><span>◈</span> Savings Goals</a>
    <a href="reports.php" class="active"><span>▥</span> Reports</a>

    <div class="menu-title">ACCOUNT</div>
    <a href="logout.php" class="logout-link"><span>⇥</span> Logout</a>

</aside>

<main class="main">

    <div class="header">
        <h1>Financial Reports</h1>
        <p>Understand your income, spending and savings performance.</p>
    </div>

    <section class="filter-panel">

        <form method="GET" action="reports.php" class="filter-form">

            <div>
                <label for="month">Select Report Month</label>

                <input
                    type="month"
                    name="month"
                    id="month"
                    value="<?php echo htmlspecialchars($selected_month); ?>"
                    required
                >
            </div>

            <button type="submit">Generate Report</button>

        </form>

    </section>

    <section class="summary-cards">

        <div class="summary-card">
            <p>Total Income</p>
            <h2><?php echo money($total_income); ?></h2>
        </div>

        <div class="summary-card">
            <p>Total Expenses</p>
            <h2><?php echo money($total_expenses); ?></h2>
        </div>

        <div class="summary-card">
            <p>Available Balance</p>
            <h2><?php echo money($balance); ?></h2>
        </div>

        <div class="summary-card">
            <p>Total Savings</p>
            <h2><?php echo money($total_saved); ?></h2>
        </div>

    </section>

    <div class="charts-grid">

        <section class="panel">

            <h3>Income vs Expenses – <?php echo htmlspecialchars($month_label); ?></h3>

            <div class="chart-container">
                <canvas id="comparisonChart"></canvas>
            </div>

        </section>

        <section class="panel">

            <h3>Expenses by Category</h3>

            <?php if (count($categories) > 0): ?>

                <div class="chart-container">
                    <canvas id="categoryChart"></canvas>
                </div>

            <?php else: ?>

                <div class="empty">
                    No expenses recorded for this month.
                </div>

            <?php endif; ?>

        </section>

    </div>

    <section class="panel">

        <h3>Savings Overview</h3>

        <div class="savings-info">

            <p>Total saved across all your savings goals</p>

            <strong><?php echo money($total_saved); ?></strong>

            <p style="margin-top:12px;">
                Target: <?php echo money($total_target); ?>
            </p>

            <div class="progress">
                <div class="progress-bar"
                     style="width: <?php echo $savings_percentage; ?>%">
                </div>
            </div>

            <p><?php echo round($savings_percentage); ?>% of total savings target achieved</p>

        </div>

    </section>

    <section class="panel">

        <h3>Transactions for <?php echo htmlspecialchars($month_label); ?></h3>

        <?php if (count($transactions) > 0): ?>

            <table>

                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Amount</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($transactions as $transaction): ?>

                        <tr>

                            <td><?php echo htmlspecialchars($transaction['description'] ?? ''); ?></td>

                            <td><?php echo htmlspecialchars($transaction['transaction_date']); ?></td>

                            <td><?php echo htmlspecialchars($transaction['type']); ?></td>

                            <td class="<?php echo $transaction['type'] === 'Income' ? 'positive' : 'negative'; ?>">
                                <?php echo $transaction['type'] === 'Income' ? '+' : '-'; ?>
                                <?php echo money($transaction['amount']); ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">
                No transactions found for <?php echo htmlspecialchars($month_label); ?>.
            </div>

        <?php endif; ?>

    </section>

    <div class="footer">
        © <?php echo date("Y"); ?> PesaWise Student Budget Tracker.
    </div>

</main>

</div>

<script>
new Chart(document.getElementById('comparisonChart'), {
    type: 'bar',
    data: {
        labels: [<?php echo json_encode($month_label); ?>],
        datasets: [
            {
                label: 'Income',
                data: [<?php echo (float)$total_income; ?>],
                backgroundColor: '#26734D'
            },
            {
                label: 'Expenses',
                data: [<?php echo (float)$total_expenses; ?>],
                backgroundColor: '#C6A75E'
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        },
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

<?php if (count($categories) > 0): ?>

new Chart(document.getElementById('categoryChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($categories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        datasets: [{
            data: <?php echo json_encode($category_totals); ?>,
            backgroundColor: [
                '#123F2C',
                '#26734D',
                '#C6A75E',
                '#76A88B',
                '#D5B878',
                '#A5C6AF',
                '#72917D',
                '#9A7B4F',
                '#B8C9BD'
            ],
            borderWidth: 2,
            borderColor: '#FFFFFF'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

<?php endif; ?>
</script>

<script src="script.js"></script>

</body>
</html>
