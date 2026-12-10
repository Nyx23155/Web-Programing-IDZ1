<?php
session_start();

$dataDir = __DIR__ . '/data';

if (!is_dir($dataDir) && !mkdir($dataDir, 0755, true)) {
    die('Не вдалося створити папку для даних.');
}

$usersFile = $dataDir . '/users.json';

function readData($file)
{
    if (!file_exists($file)) {
        return [];
    }

    $content = file_get_contents($file);
    if ($content === false) {
        die('Не вдалося прочитати файл із даними.');
    }

    $data = json_decode($content, true);
    if (!is_array($data)) {
        die('Файл із даними пошкоджений.');
    }

    return $data;
}

function saveData($file, $data)
{
    $content = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($content === false || file_put_contents($file, $content, LOCK_EX) === false) {
        die('Не вдалося зберегти дані.');
    }
}

function escape($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirectToHome()
{
    header('Location: index.php');
    exit;
}

$users = readData($usersFile);
$error = '';
$authMode = 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $username = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if ($action === 'register') {
        $authMode = 'register';
        $passwordConfirmation = isset($_POST['password_confirmation']) ? $_POST['password_confirmation'] : '';

        if (!preg_match('/^[a-z0-9_-]{3,30}$/', $username)) {
            $error = 'Ім’я користувача має містити від 3 до 30 латинських літер, цифр, дефісів або підкреслень.';
        } elseif (strlen($password) < 6) {
            $error = 'Пароль має містити щонайменше 6 символів.';
        } elseif ($password !== $passwordConfirmation) {
            $error = 'Паролі не збігаються.';
        } elseif (isset($users[$username])) {
            $error = 'Користувач із таким ім’ям уже зареєстрований.';
        } else {
            $users[$username] = password_hash($password, PASSWORD_DEFAULT);
            saveData($usersFile, $users);
            session_regenerate_id(true);
            $_SESSION['username'] = $username;
            redirectToHome();
        }
    } elseif ($action === 'login') {
        if (isset($users[$username]) && password_verify($password, $users[$username])) {
            session_regenerate_id(true);
            $_SESSION['username'] = $username;
            redirectToHome();
        } else {
            $error = 'Неправильне ім’я користувача або пароль.';
        }
    } elseif ($action === 'logout') {
        session_destroy();
        redirectToHome();
    } elseif ($action === 'add_expense' && isset($_SESSION['username'])) {
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $price = isset($_POST['price']) ? trim($_POST['price']) : '';

        if ($name === '' || strlen($name) > 320) {
            $error = 'Вкажіть назву витрати (не більше ніж 80 символів).';
        } elseif (!preg_match('/^\d+(?:[.,]\d{1,2})?$/', $price) || (float) str_replace(',', '.', $price) <= 0) {
            $error = 'Вкажіть вартість числом, більшим за нуль, і не більше ніж із двома знаками після коми.';
        } else {
            $expenseFile = $dataDir . '/expenses_' . hash('sha256', $_SESSION['username']) . '.json';
            $expenses = readData($expenseFile);
            $expenses[] = [
                'name' => $name,
                'price' => (float) str_replace(',', '.', $price)
            ];
            saveData($expenseFile, $expenses);
            redirectToHome();
        }
    }
}

$loggedIn = isset($_SESSION['username']);
$expenses = [];
$total = 0;

if ($loggedIn) {
    $expenseFile = $dataDir . '/expenses_' . hash('sha256', $_SESSION['username']) . '.json';
    $expenses = readData($expenseFile);
    foreach ($expenses as $expense) {
        $total += $expense['price'];
    }
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Калькулятор витрат</title>
    <style>
        body {
            max-width: 700px;
            margin: 30px auto;
            padding: 0 15px;
            color: #000;
            background: #fff;
            font-family: Arial, sans-serif;
        }

        input, button {
            margin: 4px 0;
            padding: 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 7px;
            border: 1px solid #000;
            text-align: left;
        }

        .error {
            color: #900;
        }

        .auth-switch {
            margin-left: 8px;
        }

        [hidden] {
            display: none !important;
        }
    </style>
</head>
<body>
    <h1>Калькулятор витрат</h1>

    <?php if ($error !== ''): ?>
        <p class="error"><?= escape($error) ?></p>
    <?php endif; ?>

    <?php if ($loggedIn): ?>
        <p>Користувач: <strong><?= escape($_SESSION['username']) ?></strong></p>
        <form method="post">
            <input type="hidden" name="action" value="logout">
            <button type="submit">Вийти</button>
        </form>

        <h2>Додати витрату</h2>
        <form method="post">
            <input type="hidden" name="action" value="add_expense">
            <label>
                Назва:
                <input type="text" name="name" maxlength="80" required>
            </label>
            <br>
            <label>
                Вартість:
                <input type="text" name="price" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" title="Введіть суму, наприклад 134,53 або 134.53" placeholder="Наприклад, 134,53" required>
            </label>
            <br>
            <button type="submit">Додати</button>
        </form>

        <h2>Мої витрати</h2>
        <?php if (count($expenses) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Назва</th>
                        <th>Вартість</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td><?= escape($expense['name']) ?></td>
                            <td><?= number_format($expense['price'], 2, ',', ' ') ?> грн</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th>Усього</th>
                        <th><?= number_format($total, 2, ',', ' ') ?> грн</th>
                    </tr>
                </tfoot>
            </table>
        <?php else: ?>
            <p>Поки що витрат немає.</p>
        <?php endif; ?>
    <?php else: ?>
        <section id="login-panel" <?= $authMode === 'register' ? 'hidden' : '' ?>>
            <h2>Вхід</h2>
            <form method="post">
                <input type="hidden" name="action" value="login">
                <label>Ім’я користувача: <input type="text" name="username" maxlength="30" autocomplete="username" required></label>
                <br>
                <label>Пароль: <input type="password" name="password" autocomplete="current-password" required></label>
                <br>
                <button type="submit">Увійти</button>
                <a class="auth-switch" href="#register-panel" id="show-register">Немає облікового запису?</a>
            </form>
        </section>

        <section id="register-panel" <?= $authMode === 'login' ? 'hidden' : '' ?>>
            <h2>Реєстрація</h2>
            <form method="post" id="register-form">
                <input type="hidden" name="action" value="register">
                <label>Ім’я користувача: <input type="text" name="username" maxlength="30" autocomplete="username" required></label>
                <br>
                <label>Пароль: <input type="password" name="password" id="register-password" minlength="6" autocomplete="new-password" required></label>
                <br>
                <label>Повторіть пароль: <input type="password" name="password_confirmation" id="password-confirmation" minlength="6" autocomplete="new-password" required></label>
                <br>
                <button type="submit">Зареєструватися</button>
                <a class="auth-switch" href="#login-panel" id="show-login">Вже маєте обліковий запис?</a>
            </form>
        </section>
    <?php endif; ?>
    <?php if (!$loggedIn): ?>
        <script>
            const loginPanel = document.getElementById('login-panel');
            const registerPanel = document.getElementById('register-panel');

            document.getElementById('show-register').addEventListener('click', (event) => {
                event.preventDefault();
                loginPanel.hidden = true;
                registerPanel.hidden = false;
            });

            document.getElementById('show-login').addEventListener('click', (event) => {
                event.preventDefault();
                registerPanel.hidden = true;
                loginPanel.hidden = false;
            });

            const password = document.getElementById('register-password');
            const confirmation = document.getElementById('password-confirmation');
            const validatePasswordConfirmation = () => {
                confirmation.setCustomValidity(
                    password.value === confirmation.value ? '' : 'Паролі не збігаються.'
                );
            };

            password.addEventListener('input', validatePasswordConfirmation);
            confirmation.addEventListener('input', validatePasswordConfirmation);
            document.getElementById('register-form').addEventListener('submit', (event) => {
                validatePasswordConfirmation();
                if (!confirmation.reportValidity()) {
                    event.preventDefault();
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>
