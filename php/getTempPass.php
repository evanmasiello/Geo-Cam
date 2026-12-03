<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";

    



if (isset($_GET["key"]) and (strlen($_GET["key"]) > 0)) {
    $key = $_GET["key"];
    
    
    
    
    
    
    $nameMail = "forgotKeys";
    $file_nameMail = $nameMail . '.json';
       
    $locationMail = $file_nameMail;
    
    if (Store::has('forgotKeys')) {
        
        $mailArr = Store::all('forgotKeys');
        
        $keyHash = hash("sha256", $key, false);
        
        $keyValid = false;
        
        $time = round(microtime(true));
        
        for ($i=0; $i < count($mailArr); $i++) {
            if (hash_equals($mailArr[$i]->key, $keyHash)) {
                $difference = $time - intval($mailArr[$i]->time);
                if ($difference >= 0 && $difference < 600) {
                    $userID = $mailArr[$i]->userId;
                    $keyValid = true;
                    $keyID = $i;
                }
            }
        }
        
        if ($keyValid) {
            
            $chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789";
            $charLen = strlen($chars) - 1;
            $tempLen = random_int(10, 14);
            $tempPass = "";
            for ($i = 0; $i < $tempLen; $i++) {
                $tempPass .= $chars[random_int(0, $charLen)];
            }
            
            $userFile = "users.json";
            
            if (Store::has('users')) {
                $userArr = Store::all('users');
                
                for ($i=0; $i < count($userArr); $i ++) {
                    if ($userArr[$i]->id == $userID) $userArr[$i]->pass = hashPassword($tempPass);
                }
                
            } else {
                echo "<h2 style='text-align:center;'>temporary password failed, please request another email</h2>";
            }
            
            if ($userID !== null and Store::save('users', $userArr)) {
                echo "<h2 style='text-align:center;'>Your temporary password is: \"$tempPass\", please reset your password once you are able to access your account</h2>";
                
                unset($mailArr[$keyID]);
                $mailArr = array_values($mailArr);
                
                for ($i=0; $i < count($mailArr); $i++) {
                    
                    
                    if ($mailArr[$i]->userId == $userID) {
                        unset($mailArr[$i]);
                    }
                }
                
                Store::save('forgotKeys', $mailArr);
            }
        } else {
            echo "<h2 style='text-align:center;'>temporary password failed, please request another email</h2>";
        }
      
    } else {
       
        echo "<h2 style='text-align:center;'>temporary password failed, please request another email</h2>";
     
    }
    

} else {
    echo "<h2 style='text-align:center;'>temporary password failed, please request another email</h2>";
}

?>