<?php
require 'classes/db1.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$result = mysqli_query($conn, "SELECT * FROM events 
                               LEFT JOIN event_info ef ON events.event_id = ef.event_id 
                               LEFT JOIN student_coordinator s ON events.event_id = s.event_id 
                               LEFT JOIN staff_coordinator st ON events.event_id = st.event_id 
                               WHERE events.type_id = $id");
?>

<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>preranosthava</title>
    <?php require 'utils/styles.php'; ?><!-- CSS links. File found in utils folder -->
</head>
<body>
    <?php require 'utils/header2.php'; ?><!-- Header content. File found in utils folder -->
    
    <div class="content"><!-- Body content holder -->
        <div class="container">
            <div class="col-md-12"><!-- Full width content holder -->
                <?php
                if (mysqli_num_rows($result) > 0) {
                    while ($row = mysqli_fetch_array($result)) {
                        include 'events.php';  
                    }
                ?>
                    <div class="col-md-12">
                        <hr>
                    </div>
                <?php } else { ?>
                    <p>No events found.</p>
                <?php } ?>
                
                <a class="btn btn-default" href="index.php"><span class="glyphicon glyphicon-circle-arrow-left"></span> Back</a>
            </div><!-- End col-md-12 -->
        </div><!-- End container -->
    </div><!-- End content -->
    
    <?php require 'utils/footer.php'; ?><!-- Footer content. File found in utils folder -->
</body>
</html>

<form action="upload_event_image.php" method="post" enctype="multipart/form-data">
  <input type="hidden" name="event_id" value="21">
  <input type="file" name="image" accept="image/jpeg,image/png,image/gif" required>
  <button type="submit">Upload Image</button>
</form>

<?php
require 'classes/db1.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['event_id'])) {
    http_response_code(400);
    echo 'Bad request';
    exit;
}

$event_id = (int)$_POST['event_id'];
if ($event_id <= 0) { echo 'Invalid event id'; exit; }

if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    echo 'Upload error';
    exit;
}

$file = $_FILES['image'];
// Basic validation
$maxBytes = 2 * 1024 * 1024; // 2MB
if ($file['size'] > $maxBytes) {
    echo 'File too large (max 2MB)';
    exit;
}

// Check MIME / actual image
$imgInfo = @getimagesize($file['tmp_name']);
if ($imgInfo === false) {
    echo 'Not a valid image';
    exit;
}
$allowedTypes = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
if (!isset($allowedTypes[$imgInfo[2]])) {
    echo 'Unsupported image type (allowed: jpg, png, gif)';
    exit;
}

$ext = $allowedTypes[$imgInfo[2]];
// Ensure images folder exists
$imagesDir = __DIR__ . '/images';
if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);

// Unique filename: event_<id>_<timestamp>.<ext>
$filename = sprintf('event_%d_%s.%s', $event_id, time(), $ext);
$destPath = $imagesDir . '/' . $filename;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    echo 'Failed to save file';
    exit;
}

// Save relative web path into DB (relative path used by your existing UI)
$webPath = 'images/' . $filename;
$stmt = $conn->prepare("UPDATE events SET img_link = ? WHERE event_id = ?");
$stmt->bind_param('si', $webPath, $event_id);
if ($stmt->execute()) {
    $stmt->close();
    // Redirect back to admin or event page
    header("Location: manage_events.php?event_id={$event_id}&upload=success");
    exit;
} else {
    echo 'DB update failed: ' . htmlspecialchars($conn->error);
    exit;
}
?>
