<?php
/* Simple coordinator management page
   Allows listing, adding, and deleting student and staff coordinators.
   - Student coordinators stored in `student_coordinator` (st_name, st_phone, event_id)
   - Staff coordinators stored in `staff_coordinator` (name, phone, event_id)

   NOTE: This is a minimal admin UI without authentication. For production, add login checks.
*/
require 'classes/db1.php';

// Handle additions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_type'])) {
    $type = $_POST['add_type'];
    $name = $conn->real_escape_string($_POST['name']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $event_id = (int)$_POST['event_id'];

    if ($type === 'student') {
        $stmt = $conn->prepare("INSERT INTO student_coordinator (st_name, st_phone, event_id) VALUES (?, ?, ?)");
        $stmt->bind_param('ssi', $name, $phone, $event_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("INSERT INTO staff_coordinator (name, phone, event_id) VALUES (?, ?, ?)");
        $stmt->bind_param('ssi', $name, $phone, $event_id);
        $stmt->execute();
        $stmt->close();
    }
    header('Location: manage_coordinators.php');
    exit;
}

// Handle deletions
if (isset($_GET['delete']) && isset($_GET['type']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $type = $_GET['type'];
    if ($type === 'student') {
        $conn->query("DELETE FROM student_coordinator WHERE sid = $id");
    } else {
        $conn->query("DELETE FROM staff_coordinator WHERE stid = $id");
    }
    header('Location: manage_coordinators.php');
    exit;
}

$student_result = $conn->query('SELECT sid, st_name, st_phone, event_id FROM student_coordinator ORDER BY sid DESC');
$staff_result = $conn->query('SELECT stid, name, phone, event_id FROM staff_coordinator ORDER BY stid DESC');
$events_result = $conn->query('SELECT event_id, event_title FROM events ORDER BY event_title ASC');
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Manage Coordinators</title>
    <?php require 'utils/styles.php'; ?>
    <style>
        .small-table { max-width: 900px; }
    </style>
</head>
<body>
    <?php require 'utils/header.php'; ?>

    <div class="content">
        <div class="container">
            <h2>Manage Coordinators</h2>

            <h3>Add Coordinator</h3>
            <form method="POST" class="form-inline">
                <select name="add_type" class="form-control">
                    <option value="student">Student Coordinator</option>
                    <option value="staff">Staff Coordinator</option>
                </select>
                <input type="text" name="name" class="form-control" placeholder="Name" required>
                <input type="text" name="phone" class="form-control" placeholder="Phone">
                <select name="event_id" class="form-control" required>
                    <option value="">Select Event</option>
                    <?php while ($er = $events_result->fetch_assoc()) { echo '<option value="'.(int)$er['event_id'].'">'.htmlspecialchars($er['event_title']).'</option>'; } ?>
                </select>
                <button type="submit" class="btn btn-primary">Add</button>
            </form>

            <hr>

            <h3>Student Coordinators</h3>
            <table class="table small-table">
                <thead><tr><th>Name</th><th>Phone</th><th>Event ID</th><th>Action</th></tr></thead>
                <tbody>
                <?php while ($row = $student_result->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['st_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['st_phone']); ?></td>
                        <td><?php echo (int)$row['event_id']; ?></td>
                        <td><a href="?delete=1&type=student&id=<?php echo (int)$row['sid']; ?>" class="btn btn-danger btn-sm">Delete</a></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>

            <h3>Staff Coordinators</h3>
            <table class="table small-table">
                <thead><tr><th>Name</th><th>Phone</th><th>Event ID</th><th>Action</th></tr></thead>
                <tbody>
                <?php while ($row = $staff_result->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                        <td><?php echo (int)$row['event_id']; ?></td>
                        <td><a href="?delete=1&type=staff&id=<?php echo (int)$row['stid']; ?>" class="btn btn-danger btn-sm">Delete</a></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>

        </div>
    </div>

    <?php require 'utils/footer.php'; ?>
</body>
</html>
