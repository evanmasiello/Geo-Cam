<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





#error_log("in follow user");

if(isset($_POST["id"]) and isset($_POST["session"]) and Store::has('sessions')){
    
    
        
        
    
    try {
        
    #error_log("status was closed");
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $response = 0;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    
                    //#error_log("user id is: " . $users[$m]->id);
                    
                    //#error_log("email is verified: " . $users[$m]->emailIsVerified);
                    
                    if ($users[$m]->emailIsVerified) {
                        $userIDStore = $m;
                        
                        #error_log("in email is verified");
                        
                        if ($users[$m]->followed !== null) {
                            $userFollowed = json_decode($users[$m]->followed);
                            #error_log("user followed is " . $userFollowed);
                        } else {
                            $userFollowed = array();
                        }
                        
                        for ($i=0; $i < count($userFollowed); $i++) {
                            if (intval($userFollowed[$i]) == intval($_POST["id"])) $validSession = true;
                        }
                        
                    } else {
                        
                        //#error_log("email is not confirmed");
                        
                        $response = "emailNotConfirmed";
                    }
                } else {
                    //$response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
    
        $FollowId = $_POST["id"];
        
        if (($key = array_search(intval($FollowId), $userFollowed)) !== false) {
            unset($userFollowed[$key]);
        }

        #array_push($userFollowed, intval($FollowId));
        
        $users[$userIDStore]->followed = json_encode(array_values($userFollowed));
        
        #error_log("users followed " . $users[$userIDStore]->followed);
        
        #if (!strpos($users[$userIDStore]->followed,"[")) $users[$userIDStore]->followed = "[" . $FollowId;
        #if (!strpos($users[$userIDStore]->followed,"]")) $users[$userIDStore]->followed = $users[$userIDStore]->followed . "]";
        
        if (Store::save('users', $users)) {
            for ($b=0; $b < count($users); $b++) {
                for ($c=0; $c < count($userFollowed); $c++) {
                    if ($users[$b]->id == $userFollowed[$c]) {
                        $userFollowed[$c] = Array (
                            "id" => $users[$b]->id,
                            "name" => $users[$b]->user,
                        );
                    }
                }
            }
            
            $response = json_encode(array_values($userFollowed));
            
            sendMessage("Oh not nice! " . $users[$userIDStore]->user . " just unfollowed user #" . $FollowId);
            logAction($users[$userIDStore]->user . " (user id " . $users[$userIDStore]->id . ") unfollowed user #" . $FollowId);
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