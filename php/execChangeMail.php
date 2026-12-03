<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";





if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["pass"]) and isset($_POST["newMail"])) {
    
    
    
        
    
    try {
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $email = $_POST["newMail"];
    
    $validSession = false;
    
    //do shit to make sure that files are stored with good error messages
    //verify mail is unique and proper
    //save new user info and resent verification state
    
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID and verifyPassword($_POST["pass"], $users[$m]->pass)) {
                    $validSession = true;
                    $userObj = $users[$m];
                    $userIdSave = $m;
                    $uname = $users[$m]->user;
                } else {
                    $response = 0;
                }
            }
            
        }
    }
    
    $emailNotUsed = true;
    
    for ($x=0; $x < count($users); $x++) {
        //if ($x != $userIdSave) {
                
            $emailSub1 = str_replace(".", "", strtok(strtolower($users[$x]->email), '@'));
            $emailSub2 = str_replace(".", "", strtok(strtolower($email), '@'));
                
            $emailEnd1 = substr(strtolower($users[$x]->email), strpos(strtolower($users[$x]->email), "@"));
            $emailEnd2 = substr(strtolower($email), strpos(strtolower($email), "@"));
                
            $emailFilter1 = $emailSub1 . $emailEnd1;
            $emailFilter2 = $emailSub2 . $emailEnd2;
                
            if (strtolower($users[$x]->email) == strtolower($email) or $emailFilter1 == $emailFilter2) {
                if ($x == $userIdSave) {
                    $emailNotUsed = false;
                    //echo "badEmail";
                    $response = "badEmailUsed";
                } else {
                    $emailNotUsed = false;
                    //echo "badEmail";
                    $response = "mailUsed";
                }
            }
                
            if (str_contains($emailFilter2, "@") and str_contains($emailFilter2, ".")) {
                $emailValid = true;
            } else {
                $emailValid = false;
            }
        
        //}
    }
    
    if ($validSession) {
        
        if ($emailNotUsed) {
            
            if ($emailValid) {
        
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
                
                $to_email = $_POST["newMail"];
                $secondCount = $time % 6000000;
                $dateString = date("m/d/Y");
                $subject = "Confirm Geo Cam Email ($dateString - $secondCount)";
                // $body = "Hi $uname,\n\nPlease confirm your email for your Geo Cam account by clicking this link: https://geocam.app/php/confirmMail.php?key=" . $key . "\n\nThanks,\nGeo Cam Team";
                $body = "<h2 style='text-align: center;'>Confirm Geo Cam Email:</h2><h3 style='text-align: center;'>Username: $uname</h3><h3 style='text-align: center;'><a href='https://geocam.app/php/confirmMail.php?key=" . $key . "'>Confirm Email</a></h3>";
                $headers = "From: no-reply@geocam.app\r\n";
                $headers .= "MIME-Version: 1.0\r\n";
                $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            
                // encode array to json
                $jsonMail = json_encode($jsonArrayMail);
                
                $users[$userIdSave]->email = $_POST["newMail"];
                $users[$userIdSave]->emailIsVerified = false;
                
                if (Store::save('mailKeys', json_decode($jsonMail)) and mail($to_email, $subject, $body, $headers) and Store::save('users', $users)) {
                    $response = 1;
                    sendMessage("Look at that! " . $users[$userIdSave]->user . " changed their email");
                    logAction($users[$userIdSave]->user . " (user id " . $uID . ") changed their email");
                } else {
                    $response = "mailSend";
                }
            
            } else {
                $response = "badMail";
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