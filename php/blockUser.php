<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





#error_log("in follow user");

if(isset($_POST["name"]) and isset($_POST["session"]) and Store::has('sessions')){
    
    
        
        
    
    try {
        
    $FollowId = $_POST["name"];
        
    #error_log("status was closed");
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $response = 0;
    
    $userNameExists = false;
    
    $shouldPush = true;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
            
            $stillNeedToLoop = true;
            
            for ($m=0; $m < count($users) && $stillNeedToLoop; $m++) {
                if (strtolower($users[$m]->user) == strtolower($FollowId)) {
                    $FollowId = $users[$m]->id;
                    $userNameExists = true;
                    $stillNeedToLoop = false;
                }
            }
            
            if ($userNameExists) {
                for ($m=0; $m < count($users); $m++) {
                    if ($users[$m]->id == $uID) {
                        
                        //#error_log("user id is: " . $users[$m]->id);
                        
                        //#error_log("email is verified: " . $users[$m]->emailIsVerified);
                        
                        if ($users[$m]->emailIsVerified) {
                            $validSession = true;
                            $userIDStore = $m;
                            
                            if ($users[$m]->id == $FollowId) $shouldPush = false;
                            
                            #error_log("in email is verified");
                            
                            if ($users[$m]->blocked !== null) {
                                $userBlocked = json_decode($users[$m]->blocked);
                                #error_log("user blocked is " . $userBlocked);
                            } else {
                                $userBlocked = array();
                            }
                            
                            for ($i=0; $i < count($userBlocked); $i++) {
                                if (intval($userBlocked[$i]) == intval($FollowId)) {
                                    $shouldPush = false;
                                }
                            }
                            
                        } else {
                            
                            //#error_log("email is not confirmed");
                            
                            $response = "emailNotConfirmed";
                        }
                    } else {
                        //$response = 0;
                    }
                }
            } else {
                $response = "userNotExists";
            }
        }
    }
    
    if ($validSession) {
        
        if ($shouldPush) {
            array_push($userBlocked, intval($FollowId));
        }
        
        $users[$userIDStore]->blocked = json_encode($userBlocked);
        
        #error_log("users blocked " . $users[$userIDStore]->blocked);
        
        #if (!strpos($users[$userIDStore]->blocked,"[")) $users[$userIDStore]->blocked = "[" . $FollowId;
        #if (!strpos($users[$userIDStore]->blocked,"]")) $users[$userIDStore]->blocked = $users[$userIDStore]->blocked . "]";
        
        $blockedUsersHold = $userBlocked;
        
        if (Store::save('users', $users)) {
            for ($b=0; $b < count($users); $b++) {
                for ($c=0; $c < count($userBlocked); $c++) {
                    if ($users[$b]->id == $userBlocked[$c]) {
                        $userBlocked[$c] = Array (
                            "id" => $users[$b]->id,
                            "name" => $users[$b]->user,
                        );
                    }
                }
            }
            
            $response = json_encode($userBlocked);
            
            sendMessage("Oh boy! " . $users[$userIDStore]->user . " just blocked user #" . $FollowId);
            logAction($users[$userIDStore]->user . " (user id " . $users[$userIDStore]->id . ") blocked user #" . $FollowId);
        } else {
            $response = 0;
        }
    
    }
    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
       #error_log($e->getMessage());
    }
    
    
} else {
    $response = 0;
}

echo $response;




?>