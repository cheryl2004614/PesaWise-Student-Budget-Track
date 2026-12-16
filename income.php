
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

// Save income
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $source = trim($_POST['source'] ?? "");
    $amount = $_POST['amount'] ?? "";
    $income_date = $_POST['income_date'] ?? "";

    if (
        $source === "" ||
        !is_numeric($amount) ||
        (float)$amount <= 0 ||
        $income_date === ""
    ) {
        $message = "Please enter a valid source, amount and date.";
        $message_type = "error";

    } elseif (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $income_date) ||
        !checkdate(
            (int)substr($income_date, 5, 2),
            (int)substr($income_date, 8, 2),
            (int)substr($income_date, 0, 4)
        ) ||
        $income_date > date("Y-m-d")
    ) {
        $message = "Please enter a valid date that is not in the future.";
        $message_type = "error";

    } else {
        $stmt = $conn->prepare(
            "INSERT INTO income (student_id, source, amount, income_date)
             VALUES (?, ?, ?, ?)"
        );

        if ($stmt) {
            $amount = (float)$amount;
            $stmt->bind_param("isds", $student_id, $source, $amount, $income_date);

            if ($stmt->execute()) {
                $message = "Income recorded successfully!";
                $message_type = "success";
            } else {
                $message = "Unable to save income. Please try again.";
                $message_type = "error";
            }

            $stmt->close();
        } else {
            $message = "Unable to process your request. Please try again.";
            $message_type = "error";
        }
    }
}

// Get income records for this student
$stmt = $conn->prepare(
    "SELECT source, amount, income_date
     FROM income
     WHERE student_id = ?
     ORDER BY income_date DESC, id DESC"
);

$records = [];
$total_income = 0;

if ($stmt) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
        $total_income += (float)$row['amount'];
    }

    $stmt->close();
}

function money($amount) {
    return "KSh " . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PesaWise | Income</title>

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

.income-summary {
    background: #123F2C;
    color: white;
    padding: 25px;
    border-radius: 13px;
    margin-bottom: 25px;
}

.income-summary p {
    color: #D3E3D8;
    margin-bottom: 10px;
}

.income-summary h2 {
    font-size: 28px;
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

.amount {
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
        <a href="income.php" class="active"><span>↗</span> Income</a>
        <a href="expenses.php"><span>↘</span> Expenses</a>
        <a href="budgets.php"><span>▤</span> Budgets</a>
        <a href="savings.php"><span>◈</span> Savings Goals</a>
        <a href="reports.php"><span>▥</span> Reports</a>

        <div class="menu-title">ACCOUNT</div>
        <a href="logout.php" class="logout-link"><span>⇥</span> Logout</a>
    </aside>

    <main class="main">

        <div class="header">
            <h1>Income Management</h1>
            <p>Record and keep track of the money you receive.</p>
        </div>

        <div class="income-summary">
            <p>Total Income Recorded</p>
            <h2><?php echo money($total_income); ?></h2>
        </div>

        <section class="panel">

            <h3>+ Add New Income</h3>

            <?php if ($message !== ""): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="income.php">

                <div class="form-grid">

                    <div class="form-group">
                        <label for="source">Income Source</label>
                        <select name="source" id="source" required>
                            <option value="">Select income source</option>
                            <option value="Allowance">Allowance</option>
                            <option value="Bursary">Bursary</option>
                            <option value="Student Loan">Student Loan</option>
                            <option value="Salary">Salary</option>
                            <option value="Business">Business</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="amount">Amount (KSh)</label>
                        <input
                            type="number"
                            name="amount"
                            id="amount"
                            placeholder="Enter amount"
                            min="0.01"
                            step="0.01"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="income_date">Date Received</label>
                        <input
                            type="date"
                            name="income_date"
                            id="income_date"
                            max="<?php echo date('Y-m-d'); ?>"
                            value="<?php echo date('Y-m-d'); ?>"
                            required
                        >
                    </div>

                </div>

                <button type="submit">Save Income</button>

            </form>

        </section>

        <section class="panel">

            <h3>Income History</h3>

            <?php if (count($records) > 0): ?>

                <table>
                    <thead>
                        <tr>
                            <th>Income Source</th>
                            <th>Date Received</th>
                            <th>Amount</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($records as $record): ?>

                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($record['source']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($record['income_date']); ?>
                                </td>

                                <td class="amount">
                                    + <?php echo money($record['amount']); ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>

            <?php else: ?>

                <div class="empty">
                    No income records yet. Add your first income above.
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
