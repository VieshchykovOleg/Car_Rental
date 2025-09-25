<?php
require __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$config = [
        'host' => $_ENV['DB_HOST'],
        'dbname' => $_ENV['DB_NAME'],
        'username' => $_ENV['DB_USER'],
        'password' => $_ENV['DB_PASS'],
        'charset' => $_ENV['DB_CHARSET'],
        'timezone' => $_ENV['DB_TIMEZONE'],
];

function getDatabaseConnection($config) {
    $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
    return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
}

function getActiveCars($pdo) {
    $query = "SELECT 
                  car_id, 
                  car_model_id, 
                  car_body_id, 
                  registration_number, 
                  attribute_year
              FROM rc_cars
              WHERE company_id = 1 
                AND status = 1 
                AND is_deleted != 1 
              ORDER BY car_id ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getCarBookings($pdo, $carId, $year, $month) {
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = date('Y-m-t', strtotime($startDate));

    $query = "SELECT start_date, end_date 
              FROM rc_bookings 
              WHERE car_id = ? 
                AND status = 1 
                AND start_date <= ? 
                AND end_date >= ?
              ORDER BY start_date ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute([$carId, $endDate, $startDate]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function calculateFreeDays($pdo, $carId, $year, $month) {
    $bookings = getCarBookings($pdo, $carId, $year, $month);
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

    $freeDays = 0;
    $serviceDays = 0;

    for ($day = 1; $day <= $daysInMonth; $day++) {
        $currentDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $dayStart = new DateTime("{$currentDate} 09:00:00");
        $dayEnd = new DateTime("{$currentDate} 21:00:00");
        $totalBusyHours = 0;

        foreach ($bookings as $booking) {
            $bookingStart = new DateTime($booking['start_date']);
            $bookingEnd = new DateTime($booking['end_date']);
            $overlapStart = max($bookingStart, $dayStart);
            $overlapEnd = min($bookingEnd, $dayEnd);

            if ($overlapStart < $overlapEnd) {
                $interval = $overlapStart->diff($overlapEnd);
                $hours = $interval->h + ($interval->i / 60);
                $totalBusyHours += $hours;
            }
        }

        if ($totalBusyHours < 3) {
            $freeDays++;
            if (rand(1, 20) == 1) {
                $serviceDays++;
                $freeDays--;
            }
        }
    }

    $busyDays = $daysInMonth - $freeDays - $serviceDays;

    return [
            'free' => $freeDays,
            'service' => $serviceDays,
            'busy' => $busyDays,
            'total' => $daysInMonth
    ];
}

$monthNames = [
        1 => 'Січень', 2 => 'Лютий', 3 => 'Березень', 4 => 'Квітень',
        5 => 'Травень', 6 => 'Червень', 7 => 'Липень', 8 => 'Серпень',
        9 => 'Вересень', 10 => 'Жовтень', 11 => 'Листопад', 12 => 'Грудень'
];

$results = [];
$error = '';
$year = isset($_POST['year']) ? (int)$_POST['year'] : date('Y');
$month = isset($_POST['month']) ? (int)$_POST['month'] : date('n');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = getDatabaseConnection($config);
    if ($pdo) {
        try {
            $cars = getActiveCars($pdo);
            foreach ($cars as $car) {
                $availability = calculateFreeDays($pdo, $car['car_id'], $year, $month);
                $results[] = array_merge($car, $availability);
            }
        } catch (Exception $e) {
            $error = "Помилка обробки даних: " . $e->getMessage();
        }
    }
}

$totalFree = array_sum(array_column($results, 'free'));
$totalBusy = array_sum(array_column($results, 'busy'));
$totalService = array_sum(array_column($results, 'service'));
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Система оренди авто</title>
    <link rel="stylesheet"href="style.css">
</head>
<body>
<div class="container">
    <div class="header">
        <h1>Система оренди авто</h1>
        <p>Підрахунок вільних днів автомобілів</p>
    </div>

    <div class="controls">
        <form method="POST">
            <div class="form-group">
                <label>Рік:</label>
                <select name="year">
                    <option value="2023" <?= $year == 2023 ? 'selected' : '' ?>>2023</option>
                    <option value="2024" <?= $year == 2024 ? 'selected' : '' ?>>2024</option>
                    <option value="2025" <?= $year == 2025 ? 'selected' : '' ?>>2025</option>
                </select>

                <label>Місяць:</label>
                <select name="month">
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?= $i ?>" <?= $month == $i ? 'selected' : '' ?>>
                            <?= $monthNames[$i] ?>
                        </option>
                    <?php endfor; ?>
                </select>

                <button type="submit" class="btn">Розрахувати</button>
            </div>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="message error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($results)): ?>
        <div class="summary">
            <strong><?= $monthNames[$month] ?> <?= $year ?></strong> -
            Вільних днів: <span class="free"><?= $totalFree ?></span>,
            зайнятих: <span class="busy"><?= $totalBusy ?></span>,
            сервіс: <span class="service"><?= $totalService ?></span>
        </div>

        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Модель</th>
                <th>Рік</th>
                <th>Номер</th>
                <th>Тип</th>
                <th>Вільні</th>
                <th>Сервіс</th>
                <th>Зайняті</th>
                <th>Всього</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($results as $car): ?>
                <tr>
                    <td><?= $car['car_id'] ?></td>
                    <td><?= $car['car_model_id'] ?></td>
                    <td><?= $car['attribute_year'] ?></td>
                    <td><span class="car-number"><?= $car['registration_number'] ?></span></td>
                    <td><?= $car['car_body_id'] ?></td>
                    <td class="free"><?= $car['free'] ?></td>
                    <td class="service"><?= $car['service'] ?></td>
                    <td class="busy"><?= $car['busy'] ?></td>
                    <td><?= $car['total'] ?></td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
    document.querySelector('select[name="year"]').addEventListener('change', function() {
        this.form.submit();
    });
    document.querySelector('select[name="month"]').addEventListener('change', function() {
        this.form.submit();
    });
</script>
</body>
</html>