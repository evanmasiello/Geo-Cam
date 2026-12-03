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
                    
                    unset($userObj->pass, $userObj->email);
                    
                    if ($users[$m]->blocked != null) {
                        $userBlocked = json_decode($users[$m]->blocked);   
                    } else {
                        $userBlocked = [];
                    }
                    
                    if ($users[$m]->followed != null) {
                        $userFollowed = json_decode($users[$m]->followed);
                    } else {
                        $userFollowed = [];
                    }
                    
                    $myFollowedIds = $userFollowed;
                    
                    for ($b=0; $b < count($users); $b++) {
                        for ($c=0; $c < count($userBlocked); $c++) {
                            if ($users[$b]->id == $userBlocked[$c]) {
                                $userBlocked[$c] = Array (
                                    "id" => $users[$b]->id,
                                    "name" => $users[$b]->user,
                                );
                            }
                        }
                        for ($c=0; $c < count($userFollowed); $c++) {
                            if ($users[$b]->id == $userFollowed[$c]) {
                                $userFollowed[$c] = Array (
                                    "id" => $users[$b]->id,
                                    "name" => $users[$b]->user,
                                );
                            }
                        }
                    }
                    
                    // The three "me" lists used by the feed filters, computed in
                    // the same pass so the client does not need three extra
                    // requests on every session check.
                    $followingMe = [];
                    $blockedMe = [];
                    $followLiked = [];
                    
                    for ($o=0; $o < count($users); $o++) {
                        $otherFollowed = json_decode($users[$o]->followed ?? '[]');
                        if (is_array($otherFollowed) && in_array($uID, $otherFollowed)) {
                            array_push($followingMe, $users[$o]->id);
                        }
                        
                        $otherBlocked = json_decode($users[$o]->blocked ?? '[]');
                        if (is_array($otherBlocked) && in_array($uID, $otherBlocked)) {
                            array_push($blockedMe, $users[$o]->id);
                        }
                        
                        if (in_array($users[$o]->id, $myFollowedIds)) {
                            $otherLikes = json_decode($users[$o]->likes ?? '[]');
                            if (is_array($otherLikes)) {
                                $followLiked = array_merge($followLiked, $otherLikes);
                            }
                        }
                    }
                    
                    $userObj->followingMe = $followingMe;
                    $userObj->blockedMe = $blockedMe;
                    $userObj->followLiked = $followLiked;
                    
                    $userObj->blocked = json_encode($userBlocked);
                    $userObj->followed = json_encode($userFollowed);
                    
                }
            }
            
        }
    }
    
    if ($validSession) {
    
        //$userObj
        
        echo json_encode($userObj);
    
} else {
    echo "invalidSession";
}

} else {
    echo "invalidSession";
}

?>