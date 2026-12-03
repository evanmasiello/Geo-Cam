<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";





if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["pass"]) and isset($_POST["passNew"]) and strlen($_POST["passNew"])) {
    
    
    
        
    
    try {
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $newPass = hashPassword($_POST["passNew"]);
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            $validSession = true;
        }
    }
    
    if ($validSession) {
        $users = Store::all('users');
        
        $response = "badPass";
        
        for ($i=0; $i < count($users); $i++) {
            
            //error_log("user id: " . $users[$i]->id);
            //error_log("uID: " . $uID);
            //error_log("pass: " . $users[$i]->pass);
            //error_log("old pass: " . $oldPass);
            
            
            if ($users[$i]->id == $uID and verifyPassword($_POST["pass"], $users[$i]->pass)) {
                
                $users[$i]->pass = $newPass;
                
                $time = strval(round(microtime(true)));
                $sessionNew = bin2hex(random_bytes(32));
                
                $keptSessions = [];
                for ($r=0; $r < count($sessions); $r++) {
                    if ($sessions[$r]->userId != $uID) array_push($keptSessions, $sessions[$r]);
                }
                $sessions = $keptSessions;
                
                $newSet = Array (
                    "key" => hash("sha256", $sessionNew, false),
                    "userId" => $uID,
                    "time" => $time,
                );
                array_push($sessions, $newSet);
                
                if (Store::save('users', $users) && Store::save('sessions', $sessions)) {
                    $response = $sessionNew;
                    sendMessage("Look at that! " . $users[$i]->user . " changed their password");
                    logAction($users[$i]->user . " (user id " . $uID . ") changed their password");
                }
                
            }
        }
    
    } else {
        $response = "badSession";
    }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
    

} else {
    $response = ""; //bad post";
}

echo $response;



?>