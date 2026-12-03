<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";






    
    
    


$filename = "users.json";

if(isset($_POST["likes"]) and Store::has('users') and isset($_POST["session"]) and Store::has('sessions')){
    
    $likes = $_POST["likes"];
    $users = Store::all('users');
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessions = array_values($sessions);
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $validSession = true;
            $userIDNum = $sessions[$r]->userId;
        }
    }
    
    
    
    if ($validSession) {
        $decoded = json_decode($_POST["likes"], true);
        if (!is_array($decoded)) {
            $response = 0;
        } else {
            $decoded = array_values(array_unique(array_map('intval', $decoded)));
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $userIDNum and $users[$m]->emailIsVerified) {
                    $users[$m]->likes = json_encode($decoded);
                }
            }
            $response = 1;
        }

        if ($response == 1) {
            $json = json_encode($users);
            Store::save('users', json_decode($json)); //generate json file
        }
    } else {
        $response = 0;
    }

    echo $response;
    
}


?>