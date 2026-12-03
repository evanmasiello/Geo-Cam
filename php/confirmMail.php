<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$reponse = "<h2 style='text-align:center;'>email confirmation failed</h2>";

if (isset($_GET["key"]) and (strlen($_GET["key"]) > 0)) {
    $key = $_GET["key"];
    
    
    
    
    
    try {
    
    
    $nameMail = "mailKeys";
    $file_nameMail = $nameMail . '.json';
       
    $locationMail = $file_nameMail;
    
    if (Store::has('mailKeys')) {
        
        $mailArr = Store::all('mailKeys');
        
        $keyHash = hash("sha256", $key, false);
        
        $keyValid = false;
        
        for ($i=0; $i < count($mailArr); $i++) {
            if (hash_equals($mailArr[$i]->key, $keyHash)) {
                $userID = $mailArr[$i]->userId;
                $keyValid = true;
                $keyID = $i;
            }
        }
        
        if ($keyValid) {
            
            $userFile = "users.json";
            
            if (Store::has('users')) {
                $userArr = Store::all('users');
                
                for ($i=0; $i < count($userArr); $i++) {
                    if ($userArr[$i]->id == $userID) $userIdLegit = $i;
                }
                
                $userArr[$userIdLegit]->emailIsVerified = true;
                
                $uname = $userArr[$userIdLegit]->user;
                
            } else {
                $reponse = "<h2 style='text-align:center;'>email confirmation failed</h2>";
            }
            
            if (Store::save('users', $userArr)) {
                $reponse = "<h2 style='text-align:center;'>Your email has been confirmed!</h2>";
                
                sendMessage("Look at that! " . $uname . " confirmed their email");
                
                unset($mailArr[$keyID]);
                
                if (Store::save('mailKeys', $mailArr)) {
                    
                }
            }
        } else {
            $reponse = "<h2 style='text-align:center;'>email confirmation failed</h2>";
        }
      
    } else {
       
        $reponse = "<h2 style='text-align:center;'>email confirmation failed</h2>";
     
    }    
        
    } catch (Throwable $e) {
       //$reponse = 'And my error is: ' . $e->getMessage();
    }
    

}

echo $reponse;


?>