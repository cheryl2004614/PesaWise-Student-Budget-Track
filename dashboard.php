
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$student_name = $_SESSION['student_name'] ?? "Student";

$month_start = date("Y-m-01");
$month_end = date("Y-m-t");

function getTotal($conn, $sql, $student_id, $start, $end) {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param("iss", $student_id, $start, $end);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row['total'] ?? 0;
}

$total_income = getTotal(
    $conn,
    "SELECT COALESCE(SUM(amount),0) AS total FROM income
     WHERE student_id=? AND income_date BETWEEN ? AND ?",
    $student_id, $month_start, $month_end
);

$total_expenses = getTotal(
    $conn,
    "SELECT COALESCE(SUM(amount),0) AS total FROM expenses
     WHERE student_id=? AND expense_date BETWEEN ? AND ?",
    $student_id, $month_start, $month_end
);

$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(amount),0) AS total FROM budgets
     WHERE student_id=? AND budget_month=?"
);

$stmt->bind_param("is", $student_id, $month_start);
$stmt->execute();
$monthly_budget = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(saved_amount),0) AS saved,
            COALESCE(SUM(target_amount),0) AS target
     FROM savings_goals WHERE student_id=?"
);

$stmt->bind_param("i", $student_id);
$stmt->execute();
$savings = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_saved = (float)$savings['saved'];
$total_target = (float)$savings['target'];

$total_income = (float)$total_income;
$total_expenses = (float)$total_expenses;
$monthly_budget = (float)$monthly_budget;

$balance = $total_income - $total_expenses;

$budget_percentage = $monthly_budget > 0
    ? min(100, ($total_expenses / $monthly_budget) * 100)
    : 0;

$savings_percentage = $total_target > 0
    ? min(100, ($total_saved / $total_target) * 100)
    : 0;

$budget_remaining = $monthly_budget - $total_expenses;

$categories = [];
$category_amounts = [];

$stmt = $conn->prepare(
    "SELECT category, SUM(amount) AS total
     FROM expenses
     WHERE student_id=? AND expense_date BETWEEN ? AND ?
     GROUP BY category ORDER BY total DESC"
);

$stmt->bind_param("iss", $student_id, $month_start, $month_end);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $categories[] = $row['category'];
    $category_amounts[] = (float)$row['total'];
}

$stmt->close();

$transactions = [];

$sql = "
    SELECT source AS title, amount, income_date AS transaction_date,
           'Income' AS type
    FROM income WHERE student_id=?

    UNION ALL

    SELECT category AS title, amount, expense_date AS transaction_date,
           'Expense' AS type
    FROM expenses WHERE student_id=?

    ORDER BY transaction_date DESC
    LIMIT 6
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $transactions[] = $row;
}

$stmt->close();

$days_elapsed = (int)date("j");

$average_daily_spending = $days_elapsed > 0
    ? $total_expenses / $days_elapsed
    : 0;

$days_left_estimate = $average_daily_spending > 0
    ? max(0, floor(max(0, $balance) / $average_daily_spending))
    : null;

function money($amount) {
    return "KSh " . number_format((float)$amount, 2);
}

$month_name = date("F Y");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PesaWise | Dashboard</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: "Segoe UI", Arial, sans-serif;
}

body {
    background: #F5F7F5;
    color: #26382E;
}

.layout {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    background: #123F2C;
    color: white;
    padding: 30px 18px;
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    overflow-y: auto;
}

.logo {
    font-size: 27px;
    font-weight: 800;
    margin: 0 0 45px 12px;
    letter-spacing: -1px;
}

.logo span {
    color: #D7B96D;
}

.menu-title {
    color: #9EB8A8;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1.5px;
    margin: 25px 12px 13px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #E4EEE7;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 9px;
    margin-bottom: 7px;
    font-size: 14px;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #26734D;
    color: white;
}

.sidebar a.active {
    border-left: 3px solid #D7B96D;
}

.nav-icon {
    width: 22px;
    text-align: center;
    font-size: 18px;
}

/* MAIN AREA */

.main {
    margin-left: 250px;
    width: calc(100% - 250px);
    padding: 32px 35px;
}

/* TOPBAR */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

.topbar h1 {
    font-size: 27px;
    color: #173F2C;
    margin-bottom: 7px;
}

.topbar p {
    color: #89958D;
    font-size: 14px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    padding: 10px 16px;
    border: 1px solid #E8EEE9;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.03);
}

.avatar {
    width: 42px;
    height: 42px;
    background: #DCEBE1;
    color: #123F2C;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 18px;
    font-weight: bold;
}

.profile strong {
    font-size: 13px;
}

.profile small {
    color: #89958D;
    font-size: 11px;
}

/* WELCOME BANNER */

.welcome-banner {
    background: linear-gradient(115deg, #123F2C, #26734D);
    color: white;
    padding: 25px 28px;
    border-radius: 16px;
    margin-bottom: 27px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    box-shadow: 0 7px 20px rgba(18,63,44,.12);
}

.welcome-banner h2 {
    font-size: 21px;
    margin-bottom: 8px;
}

.welcome-banner p {
    color: #D6E6DB;
    font-size: 13px;
}

.welcome-date {
    background: rgba(255,255,255,.12);
    padding: 12px 17px;
    border-radius: 9px;
    font-size: 13px;
    white-space: nowrap;
}

/* ALERTS */

.alert {
    padding: 15px 18px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
    line-height: 1.5;
}

.alert-danger {
    background: #FCEBE8;
    color: #A43F35;
    border: 1px solid #F4D2CC;
}

.alert-warning {
    background: #FFF5E3;
    color: #8B6421;
    border: 1px solid #F3E2BC;
}

/* SUMMARY CARDS */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 27px 0 16px;
}

.section-heading h3 {
    font-size: 17px;
    color: #173F2C;
}

.section-heading small {
    color: #89958D;
    font-size: 12px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
}

.summary-card {
    background: white;
    border: 1px solid #E9EFEB;
    border-radius: 14px;
    padding: 21px;
    box-shadow: 0 4px 14px rgba(0,0,0,.025);
    transition: .2s;
}

.summary-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(0,0,0,.06);
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.card-top p {
    color: #849087;
    font-size: 13px;
}

.card-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 20px;
}

.income-icon {
    background: #E3F3E8;
    color: #26734D;
}

.expense-icon {
    background: #FCEAE7;
    color: #CF6558;
}

.balance-icon {
    background: #E8EFFB;
    color: #4776B5;
}

.budget-icon {
    background: #F8F1DF;
    color: #B18A36;
}

.summary-card h2 {
    font-size: 20px;
    color: #173F2C;
    overflow-wrap: anywhere;
}

.card-note {
    color: #A0AAA3;
    font-size: 11px;
    margin-top: 9px;
}

/* CONTENT PANELS */

.content-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 20px;
    margin-top: 22px;
}

.panel {
    background: white;
    border: 1px solid #E9EFEB;
    border-radius: 14px;
    padding: 24px;
    box-shadow: 0 4px 14px rgba(0,0,0,.025);
    min-width: 0;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 23px;
}

.panel-heading h3 {
    font-size: 16px;
    color: #173F2C;
}

.panel-heading small {
    color: #89958D;
    font-size: 12px;
}

.chart-container {
    height: 265px;
    position: relative;
}

.category-empty {
    color: #89958D;
    text-align: center;
    padding: 85px 10px;
    font-size: 13px;
}

/* SAVINGS */

.savings-amount {
    color: #123F2C;
    font-size: 27px;
    font-weight: 800;
    margin: 13px 0 7px;
}

.muted {
    color: #89958D;
    font-size: 12px;
    line-height: 1.6;
}

.progress {
    height: 11px;
    background: #E8EEE9;
    border-radius: 20px;
    overflow: hidden;
    margin: 17px 0 10px;
}

.progress-bar {
    height: 100%;
    background: linear-gradient(90deg, #26734D, #73A887);
    border-radius: 20px;
}

.progress-label {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    color: #89958D;
}

.estimate {
    background: #F0F6F1;
    border: 1px solid #E2EEE4;
    padding: 17px;
    border-radius: 11px;
    margin-top: 27px;
}

.estimate h4 {
    color: #26734D;
    font-size: 13px;
    margin-bottom: 9px;
}

.estimate strong {
    color: #173F2C;
    font-size: 23px;
    display: block;
    margin-bottom: 5px;
}

/* BUDGET PROGRESS */

.budget-panel {
    margin-top: 21px;
}

.budget-info {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin: 12px 0;
    font-size: 13px;
}

.budget-info strong {
    color: #173F2C;
}

.budget-status {
    font-size: 12px;
    color: #89958D;
    margin-top: 9px;
}

/* TRANSACTIONS */

.transactions-panel {
    margin-top: 22px;
}

.transaction-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 16px 0;
    border-bottom: 1px solid #EDF1EE;
}

.transaction-row:last-child {
    border-bottom: none;
}

.transaction-left {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.transaction-icon {
    width: 39px;
    height: 39px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 17px;
    flex-shrink: 0;
}

.income-transaction {
    background: #E3F3E8;
    color: #26734D;
}

.expense-transaction {
    background: #FCEAE7;
    color: #CF6558;
}

.transaction-name {
    font-weight: 600;
    font-size: 13px;
    margin-bottom: 5px;
    overflow-wrap: anywhere;
}

.transaction-date {
    color: #89958D;
    font-size: 11px;
}

.positive {
    color: #26734D;
    font-weight: bold;
    font-size: 13px;
    white-space: nowrap;
}

.negative {
    color: #D45C4C;
    font-weight: bold;
    font-size: 13px;
    white-space: nowrap;
}

.footer {
    text-align: center;
    color: #9AA59E;
    font-size: 11px;
    padding: 30px 0 8px;
}

/* RESPONSIVE DESIGN */

@media (max-width: 1150px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .layout {
        display: block;
    }

    .sidebar {
        position: relative;
        width: 100%;
        padding: 17px 12px;
    }

    .logo {
        margin: 5px 8px 17px;
    }

    .menu-title {
        display: none;
    }

    .sidebar a {
        display: inline-flex;
        padding: 9px 10px;
        margin: 3px 1px;
        font-size: 12px;
        gap: 6px;
    }

    .nav-icon {
        font-size: 15px;
        width: auto;
    }

    .main {
        width: 100%;
        margin-left: 0;
        padding: 20px 14px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .topbar h1 {
        font-size: 23px;
    }

    .welcome-banner {
        flex-direction: column;
        align-items: flex-start;
        padding: 21px;
    }

    .welcome-banner h2 {
        font-size: 18px;
    }

    .cards {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 18px;
    }

    .chart-container {
        height: 240px;
    }
}

@media (max-width: 380px) {
    .sidebar a {
        font-size: 11px;
        padding: 8px;
    }

    .summary-card h2 {
        font-size: 18px;
    }
}
</style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="logo">Pesa<span>Wise</span>.</div>

        <div class="menu-title">MAIN MENU</div>

        <a href="dashboard.php" class="active">
            <span class="nav-icon">▦</span> Dashboard
        </a>

        <a href="income.php">
            <span class="nav-icon">↗</span> Income
        </a>

        <a href="expenses.php">
            <span class="nav-icon">↘</span> Expenses
        </a>

        <a href="budgets.php">
            <span class="nav-icon">▤</span> Budgets
        </a>

        <a href="savings.php">
            <span class="nav-icon">◈</span> Savings Goals
        </a>

        <a href="reports.php">
            <span class="nav-icon">▥</span> Reports
        </a>

        <div class="menu-title">ACCOUNT</div>

        <a href="logout.php" class="logout-link">
            <span class="nav-icon">⇥</span> Logout
        </a>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main">

        <!-- TOPBAR -->
        <header class="topbar">

            <div>
                <h1>Dashboard</h1>
                <p>Your personal financial overview.</p>
            </div>

            <div class="profile">

                <div class="avatar">
                    <?php echo htmlspecialchars(strtoupper(substr($student_name, 0, 1))); ?>
                </div>

                <div>
                    <strong><?php echo htmlspecialchars($student_name); ?></strong><br>
                    <small>Student Account</small>
                </div>

            </div>

        </header>


        <!-- WELCOME BANNER -->
        <section class="welcome-banner">

            <div>
                <h2>Hello, <?php echo htmlspecialchars($student_name); ?>! 👋</h2>
                <p>Take control of your money. Plan better, spend wisely and save more.</p>
            </div>

            <div class="welcome-date">
                📅 <?php echo htmlspecialchars($month_name); ?>
            </div>

        </section>


        <!-- BUDGET ALERTS -->
        <?php if ($monthly_budget > 0 && $total_expenses > $monthly_budget): ?>

            <div class="alert alert-danger">
                ⚠ You have exceeded your monthly budget. Review your spending.
            </div>

        <?php elseif ($monthly_budget > 0 && $budget_percentage >= 80): ?>

            <div class="alert alert-warning">
                ⚠ You have used <?php echo round($budget_percentage); ?>% of your monthly budget. Keep an eye on your spending.
            </div>

        <?php endif; ?>


        <!-- FINANCIAL SUMMARY -->
        <div class="section-heading">
            <h3>Financial Overview</h3>
            <small>This month</small>
        </div>

        <section class="cards">

            <div class="summary-card">
                <div class="card-top">
                    <p>Total Income</p>
                    <div class="card-icon income-icon">↗</div>
                </div>

                <h2><?php echo money($total_income); ?></h2>
                <div class="card-note">Money received this month</div>
            </div>


            <div class="summary-card">
                <div class="card-top">
                    <p>Total Expenses</p>
                    <div class="card-icon expense-icon">↘</div>
                </div>

                <h2><?php echo money($total_expenses); ?></h2>
                <div class="card-note">Money spent this month</div>
            </div>


            <div class="summary-card">
                <div class="card-top">
                    <p>Available Balance</p>
                    <div class="card-icon balance-icon">◉</div>
                </div>

                <h2><?php echo money($balance); ?></h2>
                <div class="card-note">Income minus expenses</div>
            </div>


            <div class="summary-card">
                <div class="card-top">
                    <p>Monthly Budget</p>
                    <div class="card-icon budget-icon">▤</div>
                </div>

                <h2><?php echo money($monthly_budget); ?></h2>
                <div class="card-note">Your planned spending limit</div>
            </div>

        </section>


        <!-- CHART AND SAVINGS -->
        <section class="content-grid">

            <!-- SPENDING CHART -->
            <div class="panel">

                <div class="panel-heading">
                    <h3>Spending by Category</h3>
                    <small>This month</small>
                </div>

                <?php if (count($categories) > 0): ?>

                    <div class="chart-container">
                        <canvas id="categoryChart"></canvas>
                    </div>

                <?php else: ?>

                    <div class="category-empty">
                        <p>📊</p>
                        <br>
                        No expenses recorded this month yet.
                    </div>

                <?php endif; ?>

            </div>


            <!-- SAVINGS -->
            <div class="panel">

                <div class="panel-heading">
                    <h3>Savings Progress</h3>
                    <small>All goals</small>
                </div>

                <p class="muted">Total amount saved</p>

                <div class="savings-amount">
                    <?php echo money($total_saved); ?>
                </div>

                <p class="muted">
                    Target: <?php echo money($total_target); ?>
                </p>

                <div class="progress">
                    <div class="progress-bar"
                         style="width: <?php echo $savings_percentage; ?>%">
                    </div>
                </div>

                <div class="progress-label">
                    <span>Overall progress</span>
                    <strong><?php echo round($savings_percentage); ?>%</strong>
                </div>


                <div class="estimate">

                    <h4>◷ Money Runway Estimate</h4>

                    <?php if ($days_left_estimate !== null): ?>

                        <strong><?php echo $days_left_estimate; ?> days</strong>

                        <p class="muted">
                            Estimated days your current balance may last,
                            based on this month's average daily spending.
                        </p>

                    <?php else: ?>

                        <strong>Not enough data</strong>

                        <p class="muted">
                            Record expenses to calculate your estimated money runway.
                        </p>

                    <?php endif; ?>

                </div>

            </div>

        </section>


        <!-- BUDGET TRACKING -->
        <section class="panel budget-panel">

            <div class="panel-heading">
                <h3>Monthly Budget Tracking</h3>
                <small><?php echo htmlspecialchars($month_name); ?></small>
            </div>

            <?php if ($monthly_budget > 0): ?>

                <div class="budget-info">
                    <span>Spent: <strong><?php echo money($total_expenses); ?></strong></span>
                    <span>Budget: <strong><?php echo money($monthly_budget); ?></strong></span>
                </div>

                <div class="progress">
                    <div class="progress-bar"
                         style="width: <?php echo $budget_percentage; ?>%;
                         background: <?php echo $total_expenses > $monthly_budget ? '#D45C4C' : '#26734D'; ?>;">
                    </div>
                </div>

                <div class="progress-label">
                    <span><?php echo round($budget_percentage); ?>% used</span>
                    <strong>
                        <?php
                        echo $budget_remaining >= 0
                            ? money($budget_remaining) . " remaining"
                            : money(abs($budget_remaining)) . " over budget";
                        ?>
                    </strong>
                </div>

            <?php else: ?>

                <p class="muted">
                    You have not set a budget for this month yet.
                    Visit the Budgets page to create one.
                </p>

            <?php endif; ?>

        </section>


        <!-- RECENT TRANSACTIONS -->
        <section class="panel transactions-panel">

            <div class="panel-heading">
                <h3>Recent Transactions</h3>
                <small>Latest 6 records</small>
            </div>

            <?php if (count($transactions) > 0): ?>

                <?php foreach ($transactions as $transaction): ?>

                    <div class="transaction-row">

                        <div class="transaction-left">

                            <div class="transaction-icon
                                <?php echo $transaction['type'] === 'Income'
                                    ? 'income-transaction'
                                    : 'expense-transaction'; ?>">

                                <?php echo $transaction['type'] === 'Income' ? '↗' : '↘'; ?>

                            </div>

                            <div>

                                <div class="transaction-name">
                                    <?php echo htmlspecialchars($transaction['title']); ?>
                                </div>

                                <div class="transaction-date">
                                    <?php
                                    echo htmlspecialchars(
                                        date("d M Y", strtotime($transaction['transaction_date']))
                                    );
                                    ?>
                                    · <?php echo htmlspecialchars($transaction['type']); ?>
                                </div>

                            </div>

                        </div>

                        <div class="<?php echo $transaction['type'] === 'Income' ? 'positive' : 'negative'; ?>">

                            <?php echo $transaction['type'] === 'Income' ? '+' : '-'; ?>
                            <?php echo money($transaction['amount']); ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="category-empty">
                    No transactions yet. Your income and expenses will appear here.
                </div>

            <?php endif; ?>

        </section>


        <!-- FOOTER -->
        <footer class="footer">
            © <?php echo date("Y"); ?> PesaWise Student Budget Tracker.
            Manage your money wisely.
        </footer>

    </main>

</div>


<!-- CHART SCRIPT -->
<?php if (count($categories) > 0): ?>

<script>
const categoryLabels = <?php
echo json_encode($categories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>;

const categoryValues = <?php echo json_encode($category_amounts); ?>;

new Chart(document.getElementById('categoryChart'), {

    type: 'doughnut',

    data: {
        labels: categoryLabels,

        datasets: [{
            data: categoryValues,

            backgroundColor: [
                '#123F2C',
                '#26734D',
                '#C6A75E',
                '#76A88B',
                '#D5B878',
                '#A5C6AF',
                '#72917D',
                '#A9B7AC',
                '#D18A72'
            ],

            borderWidth: 3,
            borderColor: '#FFFFFF',
            hoverOffset: 7
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        cutout: '65%',

        plugins: {
            legend: {
                position: 'bottom',

                labels: {
                    usePointStyle: true,
                    padding: 18,
                    font: {
                        size: 11
                    }
                }
            }
        }

    }

});
</script>

<?php endif; ?>

<!-- PesaWise JavaScript -->
<script src="script.js"></script>

</body>
</html>
