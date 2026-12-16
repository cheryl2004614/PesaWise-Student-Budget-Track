
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = (int)$_SESSION['student_id'];
$message = "";
$message_type = "";

// Create a new savings goal
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === "create") {

    $goal_name = trim($_POST['goal_name'] ?? "");
    $target_amount = $_POST['target_amount'] ?? "";
    $target_date = $_POST['target_date'] ?? "";

    $valid_date = false;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $target_date)) {
        $valid_date = checkdate(
            (int)substr($target_date, 5, 2),
            (int)substr($target_date, 8, 2),
            (int)substr($target_date, 0, 4)
        );
    }

    if (
        $goal_name === "" ||
        strlen($goal_name) > 150 ||
        !is_numeric($target_amount) ||
        !is_finite((float)$target_amount) ||
        (float)$target_amount <= 0 ||
        !$valid_date ||
        $target_date < date('Y-m-d')
    ) {
        $message = "Please enter valid savings goal details.";
        $message_type = "error";
    } else {

        $target_amount = (float)$target_amount;

        $stmt = $conn->prepare(
            "INSERT INTO savings_goals
            (student_id, goal_name, target_amount, saved_amount, target_date)
            VALUES (?, ?, ?, 0, ?)"
        );

        if ($stmt) {
            $stmt->bind_param(
                "isds",
                $student_id,
                $goal_name,
                $target_amount,
                $target_date
            );

            if ($stmt->execute()) {
                $message = "Savings goal created successfully!";
                $message_type = "success";
            } else {
                $message = "Unable to create your savings goal.";
                $message_type = "error";
            }

            $stmt->close();
        } else {
            $message = "Unable to prepare the savings goal request.";
            $message_type = "error";
        }
    }
}

// Add money towards an existing goal
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === "contribute") {

    $goal_id = filter_var($_POST['goal_id'] ?? '', FILTER_VALIDATE_INT);
    $contribution = $_POST['contribution'] ?? "";

    if (
        !$goal_id ||
        !is_numeric($contribution) ||
        !is_finite((float)$contribution) ||
        (float)$contribution <= 0
    ) {
        $message = "Please enter a valid contribution.";
        $message_type = "error";
    } else {

        $contribution = (float)$contribution;

        // Confirm that this goal belongs to the logged-in student
        $stmt = $conn->prepare(
            "SELECT target_amount, saved_amount
             FROM savings_goals
             WHERE id = ? AND student_id = ?"
        );

        if ($stmt) {
            $stmt->bind_param("ii", $goal_id, $student_id);
            $stmt->execute();

            $goal = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$goal) {
                $message = "Savings goal not found.";
                $message_type = "error";
            } else {

                $remaining = (float)$goal['target_amount'] - (float)$goal['saved_amount'];

                if ($remaining <= 0) {
                    $message = "This savings goal has already been completed.";
                    $message_type = "error";
                } elseif ($contribution > $remaining) {
                    $message = "That contribution is more than the remaining amount for this goal.";
                    $message_type = "error";
                } else {

                    $stmt = $conn->prepare(
                        "UPDATE savings_goals
                         SET saved_amount = saved_amount + ?
                         WHERE id = ? AND student_id = ?
                         AND saved_amount + ? <= target_amount"
                    );

                    if ($stmt) {
                        $stmt->bind_param(
                            "diid",
                            $contribution,
                            $goal_id,
                            $student_id,
                            $contribution
                        );

                        if ($stmt->execute() && $stmt->affected_rows > 0) {
                            $message = "Savings contribution added successfully!";
                            $message_type = "success";
                        } else {
                            $message = "Unable to update this savings goal. Please try again.";
                            $message_type = "error";
                        }

                        $stmt->close();
                    } else {
                        $message = "Unable to prepare the contribution request.";
                        $message_type = "error";
                    }
                }
            }
        } else {
            $message = "Unable to check your savings goal.";
            $message_type = "error";
        }
    }
}

// Get all savings goals for the logged-in student
$stmt = $conn->prepare(
    "SELECT id, goal_name, target_amount, saved_amount, target_date
     FROM savings_goals
     WHERE student_id = ?
     ORDER BY target_date ASC"
);

$goals = [];
$total_target = 0;
$total_saved = 0;

if ($stmt) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $goals[] = $row;
        $total_target += (float)$row['target_amount'];
        $total_saved += (float)$row['saved_amount'];
    }

    $stmt->close();
} else {
    $message = "Unable to load your savings goals.";
    $message_type = "error";
}

$overall_percentage = $total_target > 0
    ? min(100, ($total_saved / $total_target) * 100)
    : 0;

function money($amount) {
    return "KSh " . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PesaWise | Savings Goals</title>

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
    font-size: 21px;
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

.form-group input {
    width: 100%;
    padding: 13px;
    border: 1px solid #DCE5DE;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
    background: white;
}

.form-group input:focus {
    border-color: #26734D;
}

button {
    background: #26734D;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    margin-top: 20px;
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

/* Savings goal cards */
.goals-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.goal-card {
    border: 1px solid #E6EDE8;
    border-radius: 12px;
    padding: 22px;
    background: #FFFFFF;
}

.goal-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 20px;
}

.goal-top h4 {
    font-size: 17px;
    color: #123F2C;
    margin-bottom: 7px;
    overflow-wrap: anywhere;
}

.goal-date {
    font-size: 12px;
    color: #89958D;
}

.goal-status {
    background: #E2F3E8;
    color: #26734D;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 11px;
    white-space: nowrap;
}

.goal-status.complete {
    background: #F8F0DC;
    color: #8B6421;
}

.goal-amounts {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 9px;
    font-size: 13px;
}

.goal-amounts strong {
    color: #123F2C;
}

.progress {
    height: 10px;
    background: #E8EEE9;
    border-radius: 20px;
    overflow: hidden;
    margin-bottom: 10px;
}

.progress-bar {
    height: 100%;
    background: #26734D;
    border-radius: 20px;
}

.progress-label {
    font-size: 12px;
    color: #89958D;
    margin-bottom: 18px;
}

.contribution-form {
    border-top: 1px solid #EDF1EE;
    padding-top: 16px;
}

.contribution-form label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

.contribution-form input {
    width: 100%;
    padding: 11px;
    border: 1px solid #DCE5DE;
    border-radius: 8px;
}

.contribution-form button {
    margin-top: 10px;
    width: 100%;
}

.empty {
    text-align: center;
    padding: 35px 15px;
    color: #849087;
}

.footer {
    text-align: center;
    color: #9AA59E;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 1000px) {
    .summary-cards,
    .goals-grid {
        grid-template-columns: 1fr 1fr;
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

    .summary-cards,
    .goals-grid,
    .form-grid {
        grid-template-columns: 1fr;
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
        <a href="savings.php" class="active"><span>◈</span> Savings Goals</a>
        <a href="reports.php"><span>▥</span> Reports</a>

        <div class="menu-title">ACCOUNT</div>
        <a href="logout.php" class="logout-link"><span>⇥</span> Logout</a>
    </aside>

    <main class="main">

        <div class="header">
            <h1>Savings Goals</h1>
            <p>Set savings targets, make contributions and track your progress.</p>
        </div>

        <?php if ($message !== ""): ?>
            <div class="message <?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <section class="summary-cards">

            <div class="summary-card">
                <p>Total Savings</p>
                <h2><?php echo money($total_saved); ?></h2>
            </div>

            <div class="summary-card">
                <p>Total Target</p>
                <h2><?php echo money($total_target); ?></h2>
            </div>

            <div class="summary-card">
                <p>Overall Progress</p>
                <h2><?php echo round($overall_percentage); ?>%</h2>
            </div>

        </section>

        <section class="panel">

            <h3>+ Create a Savings Goal</h3>

            <form method="POST" action="savings.php">

                <input type="hidden" name="action" value="create">

                <div class="form-grid">

                    <div class="form-group">
                        <label for="goal_name">Goal Name</label>
                        <input
                            type="text"
                            name="goal_name"
                            id="goal_name"
                            placeholder="e.g. Buy a Laptop"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="target_amount">Target Amount (KSh)</label>
                        <input
                            type="number"
                            name="target_amount"
                            id="target_amount"
                            placeholder="Enter target amount"
                            min="0.01"
                            step="0.01"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="target_date">Target Date</label>
                        <input
                            type="date"
                            name="target_date"
                            id="target_date"
                            min="<?php echo date('Y-m-d'); ?>"
                            required
                        >
                    </div>

                </div>

                <button type="submit">Create Savings Goal</button>

            </form>

        </section>

        <section class="panel">

            <h3>My Savings Goals</h3>

            <?php if (count($goals) > 0): ?>

                <div class="goals-grid">

                    <?php foreach ($goals as $goal): ?>

                        <?php
                        $target = (float)$goal['target_amount'];
                        $saved = (float)$goal['saved_amount'];

                        $percentage = $target > 0
                            ? min(100, ($saved / $target) * 100)
                            : 0;

                        $completed = $saved >= $target;
                        $remaining = max(0, $target - $saved);
                        ?>

                        <div class="goal-card">

                            <div class="goal-top">

                                <div>
                                    <h4><?php echo htmlspecialchars($goal['goal_name']); ?></h4>

                                    <div class="goal-date">
                                        Target date: <?php echo htmlspecialchars($goal['target_date']); ?>
                                    </div>
                                </div>

                                <span class="goal-status <?php echo $completed ? 'complete' : ''; ?>">
                                    <?php echo $completed ? 'Completed' : 'In Progress'; ?>
                                </span>

                            </div>

                            <div class="goal-amounts">
                                <strong><?php echo money($saved); ?></strong>
                                <span>of <?php echo money($target); ?></span>
                            </div>

                            <div class="progress">
                                <div class="progress-bar"
                                     style="width: <?php echo $percentage; ?>%">
                                </div>
                            </div>

                            <div class="progress-label">
                                <?php echo round($percentage); ?>% completed ·
                                <?php echo money($remaining); ?> remaining
                            </div>

                            <?php if (!$completed): ?>

                                <form method="POST" action="savings.php" class="contribution-form">

                                    <input type="hidden" name="action" value="contribute">

                                    <input
                                        type="hidden"
                                        name="goal_id"
                                        value="<?php echo (int)$goal['id']; ?>"
                                    >

                                    <label for="contribution_<?php echo (int)$goal['id']; ?>">
                                        Add Savings (KSh)
                                    </label>

                                    <input
                                        type="number"
                                        name="contribution"
                                        id="contribution_<?php echo (int)$goal['id']; ?>"
                                        min="0.01"
                                        max="<?php echo $remaining; ?>"
                                        step="0.01"
                                        placeholder="Enter amount to save"
                                        required
                                    >

                                    <button type="submit">Add Contribution</button>

                                </form>

                            <?php else: ?>

                                <div class="progress-label">
                                    Congratulations! You have achieved this savings goal.
                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty">
                    You have not created any savings goals yet.
                    Create your first goal using the form above.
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
