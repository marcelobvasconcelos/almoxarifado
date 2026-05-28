<?php
require_once 'config/db.php';

$result = mysqli_query($link, "DESCRIBE usuarios");
while($row = mysqli_fetch_assoc($result)) {
    print_r($row);
}
?>
