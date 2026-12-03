<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";





if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["pass"]) and isset($_POST["newName"]) and strlen($_POST["newName"])) {
    
    $blockedWords = Store::all('blockedWords');
    
    $containsBlocked = false;
    
    $testUname = str_replace(' ', '', strtolower($_POST["newName"]));
    
    if (strtolower($_POST["newName"]) == "undefined") $charactersAreOk = false;
    
    
    for ($v=0; $v < count($blockedWords); $v++) {
        if (str_contains($testUname,$blockedWords[$v])) $containsBlocked = true;
    }
    
    if (preg_match("#^[a-zA-Z0-9äöüÄÖÜ \.\]\_\-\=\+\,\(\)\!\@\#\$\%\&\*\"\'\[]+$#", $_POST["newName"])) {
       $charactersAreOk = true; 
    } else {
        $charactersAreOk = false; 
    }
    
    if (strlen($_POST["newName"]) > 25) {
        $response = "nameTooLong";
    } else if ($containsBlocked) {
        $response = "containsBlocked";
    } else if (!$charactersAreOk) {
        $response = "containsBadChars";
    } else {
        
        
        
            
        
        try {
        
        
        $session = $_POST["session"];
        
        $sessions = Store::all('sessions');
        
        $sessionHash = hash("sha256", $session, false);
        
        $newUname = htmlspecialchars($_POST["newName"]);
        
        $newName = $_POST["newName"];
        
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
                        $oldName = $users[$m]->user;
                        $userIdSave = $m;
                    } else {
                        $response = 0;
                    }
                }
                
            }
        }
        
        if ($validSession) {
            
            $nameUsed = false;
            
            for ($i=0; $i < count($users); $i++) {
                
                if (strtolower($users[$i]->user) == strtolower($newUname)) {
                    $nameUsed = true;
                    if ($users[$i]->id == $userIdSave) {
                        $response = "badNameUsed";
                    } else {
                        $response = "badName";
                    }
                }
    
            }
            
            $users = Store::all('users');
            
            if (!$nameUsed) {
            
                for ($i=0; $i < count($users); $i++) {
                    
                    //error_log("user id: " . $users[$i]->id);
                    //error_log("uID: " . $uID);
                    //error_log("pass: " . $users[$i]->pass);
                    //error_log("old pass: " . $oldPass);
                    
                    if ($users[$i]->id == $uID) {
                        
                        if ($users[$i]->user != $newUname) {
                            $users[$i]->user = $newUname;
                            
                            if (Store::save('users', $users)) {
                                $response = 1;
                                sendMessage("Look at that! " . $oldName . " changed their username to " . $newName);
                                logAction($oldName . " (user id " . $uID . ") changed their name to " . $newName);
                            }
                        } else {
                            $response = "badNameUsed";
                        }
                        
                    }
                }
            
            }
        
        } else {
            $response = "badSession";
        }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        
    }

} else {
    $response = ""; //bad post";
}

echo $response;



?>