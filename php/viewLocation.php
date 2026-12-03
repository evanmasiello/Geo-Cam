<?php
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";
    $lat = $_GET["lat"];
    $long = $_GET["long"];
    
    header("Location: https://www.google.com/maps/place/$lat,$long");
?>