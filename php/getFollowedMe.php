<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


$response = 0;

if(isset($_POST["session"]) and Store::has('sessions')) {

    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
        
    $validSession = false;
    
    $response = 0;
    
    $userFollowing = [];
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    $validSession = true;
                    $userObj = $users[$m];
                    $userIdSave = $m;
                } else {
                    $response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
        
        $responseArr = [];
        
        $users = Store::all('users');
        
        //$uID
        
        for ($i=0; $i<count($users); $i++) {
            
            $userBlocked = [];
            
            if (isset($users[$i]->followed) && $users[$i]->followed != null) $userBlocked = json_decode($users[$i]->followed);
            
            if (in_array($uID,$userBlocked)) array_push($responseArr, $users[$i]->id);
        }
        
        $response = json_encode($responseArr);
        
    }

}

echo $response;

?>