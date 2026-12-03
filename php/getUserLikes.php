<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


if (Store::has('users') and isset($_POST["session"]) and Store::has('sessions')) {
    
    $users = Store::all('users');
    
    $session = $_POST["session"];
    
    //echo "session is " . $session;
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    for ($r=0; $r < count($sessions); $r++) {
        //echo "session hash: $sessionHash and key" . $sessions[$r]->key;
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $validSession = true;
            $userIdNum = $sessions[$r]->userId;
        }
    }
    
    if ($validSession) {
        
        for ($i = 0; $i < count($users); $i++) {
            if ($users[$i]->id == $userIdNum) echo $users[$i]->likes;
        }
    
    } else {
        echo "[]";
    }
    
} else {
    echo "[]";
}

?>