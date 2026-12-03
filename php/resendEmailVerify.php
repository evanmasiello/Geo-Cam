<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


if(isset($_POST["session"]) and Store::has('sessions')) {
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    $validSession = true;
                    $userObj = $users[$m];
                    $uname = $users[$m]->user;
                } else {
                    $response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
        
        $time = strval(round(microtime(true)));
        
        $key = bin2hex(random_bytes(32));
        $hashedKey = hash("sha256", $key, false);
        
        $nameMail = "mailKeys";
        $file_nameMail = $nameMail . '.json';
       
        $locationMail = $file_nameMail;
        
        if (Store::has('mailKeys')) {
            
            $jsonDataMail = json_encode(Store::all('mailKeys'));
            
            $jsonArrayMail = json_decode($jsonDataMail);
            
            $newSet = Array (
                "key" => $hashedKey,
                "userId" => $uID,
                "time" => $time,
            );
            
            array_push($jsonArrayMail, $newSet);
            
        } else {
            
            $jsonArrayMail = Array (
                "0" => Array (
                    "key" => $hashedKey,
                    "userId" => $uID,
                    "time" => $time,
                )
            );
            
        }
        
        $to_email = $userObj->email;
        $secondCount = $time % 6000000;
        $dateString = date("m/d/Y");
        $subject = "Confirm Geo Cam Email ($dateString - $secondCount)";
        // $body = "Hi $uname,\n\nPlease confirm your email for your Geo Cam account by clicking this link: https://geocam.app/php/confirmMail.php?key=" . $key . "\n\nThanks,\nGeo Cam Team";
        //$body = "Hi " . $userObj->user . ",\n\nPlease confirm your email for your Geo Cam account by clicking this link: https://evanmasiello.com/geogram/php/confirmMail.php?key=" . $key . "\n\nThanks,\nGeo Cam Team";
        // $headers = "From: no-reply@geocam.app";
        
        $body = "<h2 style='text-align: center;'>Confirm Geo Cam Email:</h2><h3 style='text-align: center;'>Username: $uname</h3><h3 style='text-align: center;'><a href='https://geocam.app/php/confirmMail.php?key=" . $key . "'>Confirm Email</a></h3>";
        $headers = "From: no-reply@geocam.app\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    
        // encode array to json
        $jsonMail = json_encode($jsonArrayMail);
        
        if (Store::save('mailKeys', json_decode($jsonMail)) and mail($to_email, $subject, $body, $headers)) {
            $response = 1;
        } else {
            $response = "mailSend";
        }
    
    }

} else {
    $response = ""; //bad post";
}

echo $response;

?>