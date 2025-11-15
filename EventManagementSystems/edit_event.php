<?php
require 'classes/db1.php';

$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
if ($event_id <= 0) {
    echo "Invalid event id";
    exit;
}

$message = '';

// Handle POST: update fields and optional image upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic fields
    $title = $conn->real_escape_string(trim($_POST['event_title'] ?? ''));
    $dept = $conn->real_escape_string(trim($_POST['dept'] ?? ''));
    $price = (int)($_POST['event_price'] ?? 0);
    $rules = $conn->real_escape_string(trim($_POST['rules'] ?? ''));

    // event_info fields
    $date = $_POST['Date'] ?? null;
    $time = $conn->real_escape_string(trim($_POST['time'] ?? ''));
    $location = $conn->real_escape_string(trim($_POST['location'] ?? ''));

    // coordinators
    $st_name = $conn->real_escape_string(trim($_POST['st_name'] ?? ''));
    $st_phone = $conn->real_escape_string(trim($_POST['st_phone'] ?? ''));
    $staff_name = $conn->real_escape_string(trim($_POST['staff_name'] ?? ''));
    $staff_phone = $conn->real_escape_string(trim($_POST['staff_phone'] ?? ''));

    // Update events table
    $stmt = $conn->prepare('UPDATE events SET event_title = ?, event_price = ?, dept = ?, rules = ? WHERE event_id = ?');
    $stmt->bind_param('sissi', $title, $price, $dept, $rules, $event_id);
    $stmt->execute();
    $stmt->close();

    // Update or insert event_info
    $res = $conn->query("SELECT event_id FROM event_info WHERE event_id = $event_id");
    if ($res && $res->num_rows > 0) {
        $stmt = $conn->prepare('UPDATE event_info SET Date = ?, `time` = ?, location = ? WHERE event_id = ?');
        $stmt->bind_param('sssi', $date, $time, $location, $event_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare('INSERT INTO event_info (event_id, Date, `time`, location) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isss', $event_id, $date, $time, $location);
        $stmt->execute();
        $stmt->close();
    }

    // Upsert student_coordinator
    $res = $conn->query("SELECT sid FROM student_coordinator WHERE event_id = $event_id");
    if ($res && $res->num_rows > 0) {
        $stmt = $conn->prepare('UPDATE student_coordinator SET st_name = ?, st_phone = ? WHERE event_id = ?');
        $stmt->bind_param('ssi', $st_name, $st_phone, $event_id);
        $stmt->execute();
        $stmt->close();
    } else {
        // Only insert if name provided
        if ($st_name !== '') {
            $stmt = $conn->prepare('INSERT INTO student_coordinator (st_name, st_phone, event_id) VALUES (?, ?, ?)');
            $stmt->bind_param('ssi', $st_name, $st_phone, $event_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Upsert staff_coordinator
    $res = $conn->query("SELECT stid FROM staff_coordinator WHERE event_id = $event_id");
    if ($res && $res->num_rows > 0) {
        $stmt = $conn->prepare('UPDATE staff_coordinator SET name = ?, phone = ? WHERE event_id = ?');
        $stmt->bind_param('ssi', $staff_name, $staff_phone, $event_id);
        $stmt->execute();
        $stmt->close();
    } else {
        if ($staff_name !== '') {
            $stmt = $conn->prepare('INSERT INTO staff_coordinator (name, phone, event_id) VALUES (?, ?, ?)');
            $stmt->bind_param('ssi', $staff_name, $staff_phone, $event_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Handle remote image fetch (when user pastes a URL and clicks Fetch)
    if (isset($_POST['fetch_remote']) && !empty($_POST['remote_url'])) {
        $remote = trim($_POST['remote_url']);
        if (filter_var($remote, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $remote)) {
            $maxBytes = 4 * 1024 * 1024; // 4MB
            $ok = false;
            $data = false;
            // Try cURL first
            if (function_exists('curl_init')) {
                $ch = curl_init($remote);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
                curl_setopt($ch, CURLOPT_TIMEOUT, 20);
                curl_setopt($ch, CURLOPT_USERAGENT, 'EventManagerBot/1.0');
                $data = curl_exec($ch);
                $err = curl_error($ch);
                $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($data !== false && $http >= 200 && $http < 300 && strlen($data) <= $maxBytes) $ok = true;
                if ($data !== false && strlen($data) > $maxBytes) $message = 'Remote image exceeds maximum allowed size (4MB).';
                if ($data === false) $message = 'Failed to fetch remote image: ' . $err;
            } else {
                // fallback to file_get_contents (may be disabled)
                $context = stream_context_create(['http' => ['timeout' => 10, 'user_agent' => 'EventManagerBot/1.0']]);
                $data = @file_get_contents($remote, false, $context);
                if ($data !== false && strlen($data) <= $maxBytes) $ok = true;
                if ($data !== false && strlen($data) > $maxBytes) $message = 'Remote image exceeds maximum allowed size (4MB).';
                if ($data === false) $message = 'Failed to fetch remote image.';
            }

            if ($ok && $data !== false) {
                $imgInfo = @getimagesizefromstring($data);
                $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
                if ($imgInfo !== false && isset($allowed[$imgInfo[2]])) {
                    $ext = $allowed[$imgInfo[2]];
                    $imagesDir = __DIR__ . '/images';
                    if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);
                    $filename = sprintf('event_%d_%s.%s', $event_id, time(), $ext);
                    $destPath = $imagesDir . '/' . $filename;
                    if (file_put_contents($destPath, $data) !== false) {
                        $webPath = 'images/' . $filename;
                        $stmt = $conn->prepare('UPDATE events SET img_link = ? WHERE event_id = ?');
                        $stmt->bind_param('si', $webPath, $event_id);
                        $stmt->execute();
                        $stmt->close();
                        $message = 'Remote image fetched and saved.';
                    } else {
                        $message = 'Failed to save fetched image.';
                    }
                } else {
                    $message = 'Fetched file is not a supported image type.';
                }
            }
        } else {
            $message = 'Invalid remote URL.';
        }
    }

    // Handle image upload
    if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['image'];
        $maxBytes = 4 * 1024 * 1024; // 4MB
        if ($file['size'] <= $maxBytes) {
            $imgInfo = @getimagesize($file['tmp_name']);
            $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
            if ($imgInfo !== false && isset($allowed[$imgInfo[2]])) {
                $ext = $allowed[$imgInfo[2]];
                $imagesDir = __DIR__ . '/images';
                if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);
                $filename = sprintf('event_%d_%s.%s', $event_id, time(), $ext);
                $destPath = $imagesDir . '/' . $filename;
                if (move_uploaded_file($file['tmp_name'], $destPath)) {
                    $webPath = 'images/' . $filename;
                    $stmt = $conn->prepare('UPDATE events SET img_link = ? WHERE event_id = ?');
                    $stmt->bind_param('si', $webPath, $event_id);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $message = 'Failed to save uploaded image.';
                }
            } else {
                $message = 'Unsupported image type.';
            }
        } else {
            $message = 'Image exceeds maximum allowed size (4MB).';
        }
    }

    if ($message === '') $message = 'Saved successfully.';
}

// Fetch current data
$sql = "SELECT e.*, ef.Date, ef.time, ef.location, s.st_name, s.st_phone, st.name AS staff_name, st.phone AS staff_phone
        FROM events e
        LEFT JOIN event_info ef ON e.event_id = ef.event_id
        LEFT JOIN student_coordinator s ON e.event_id = s.event_id
        LEFT JOIN staff_coordinator st ON e.event_id = st.event_id
        WHERE e.event_id = $event_id LIMIT 1";
$res = $conn->query($sql);
if (!$res || $res->num_rows === 0) {
    echo 'Event not found';
    exit;
}
$row = $res->fetch_assoc();

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Edit Event - <?php echo htmlspecialchars($row['event_title']); ?></title>
    <?php require 'utils/styles.php'; ?>
    <style>.form-row { margin-bottom: 10px; }</style>
</head>
<body>
    <?php require 'utils/header.php'; ?>

    <div class="content">
        <div class="container">
            <h2>Edit Event: <?php echo htmlspecialchars($row['event_title']); ?></h2>
            <?php if ($message) echo '<div class="alert alert-info">'.htmlspecialchars($message).'</div>'; ?>

            <form method="post" enctype="multipart/form-data">
                <div class="form-row">
                    <label>Title</label>
                    <input class="form-control" name="event_title" value="<?php echo htmlspecialchars($row['event_title']); ?>" required>
                </div>
                <div class="form-row">
                    <label>Department</label>
                    <input class="form-control" name="dept" value="<?php echo htmlspecialchars($row['dept']); ?>">
                </div>
                <div class="form-row">
                    <label>Price</label>
                    <input class="form-control" name="event_price" value="<?php echo htmlspecialchars($row['event_price']); ?>">
                </div>
                <div class="form-row">
                    <label>Rules (plain text)</label>
                    <textarea class="form-control" name="rules" rows="4"><?php echo htmlspecialchars($row['rules']); ?></textarea>
                </div>

                <h4>Event Info</h4>
                <div class="form-row">
                    <label>Date</label>
                    <input class="form-control" type="date" name="Date" value="<?php echo htmlspecialchars($row['Date']); ?>">
                </div>
                <div class="form-row">
                    <label>Time (HH:MM)</label>
                    <input class="form-control" name="time" value="<?php echo htmlspecialchars($row['time']); ?>">
                </div>
                <div class="form-row">
                    <label>Location</label>
                    <input class="form-control" name="location" value="<?php echo htmlspecialchars($row['location']); ?>">
                </div>

                <h4>Student Coordinator</h4>
                <div class="form-row">
                    <label>Name</label>
                    <input class="form-control" name="st_name" value="<?php echo htmlspecialchars($row['st_name']); ?>">
                </div>
                <div class="form-row">
                    <label>Phone</label>
                    <input class="form-control" name="st_phone" value="<?php echo htmlspecialchars($row['st_phone']); ?>">
                </div>

                <h4>Staff Coordinator</h4>
                <div class="form-row">
                    <label>Name</label>
                    <input class="form-control" name="staff_name" value="<?php echo htmlspecialchars($row['staff_name']); ?>">
                </div>
                <div class="form-row">
                    <label>Phone</label>
                    <input class="form-control" name="staff_phone" value="<?php echo htmlspecialchars($row['staff_phone']); ?>">
                </div>

                <h4>Image</h4>
                <div class="form-row">
                    <?php if (!empty($row['img_link'])) { echo '<img src="' . htmlspecialchars($row['img_link']) . '" style="max-width:250px; height:auto; display:block; margin-bottom:10px;">'; } ?>
                    <label>Remote image URL (paste and click Fetch & Save)</label>
                    <div style="display:flex; gap:8px;">
                        <input class="form-control" type="url" name="remote_url" placeholder="https://example.com/image.jpg">
                        <button class="btn btn-info" type="submit" name="fetch_remote" value="1">Fetch & Save</button>
                    </div>
                    <hr>
                    <label>Or upload image (jpg/png/gif, max 4MB)</label>
                    <input type="file" name="image" accept="image/*">
                </div>

                <button class="btn btn-success" type="submit">Save</button>
                <a class="btn btn-default" href="manage_coordinators.php">Back to admin</a>
            </form>
        </div>
    </div>

    <?php require 'utils/footer.php'; ?>
</body>
</html>
