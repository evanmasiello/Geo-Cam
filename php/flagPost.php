<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$response = 0;

if(isset($_POST["id"]) and isset($_POST["reason"]) and isset($_POST["session"]) and Store::has('sessions')) {
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    
        
        
    
    try {
    
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    if ($users[$m]->emailIsVerified) {
                        $validSession = true;   
                        $uName = $users[$m]->user;
                    } else {
                        $response = "emailNotConfirmed";
                    }
                } else {
                    //$response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
    
        $id = $_POST["id"];
        $reason = $_POST["reason"];
        $filename = "../posts/posts.json";
        $posts = Store::all('posts');
    
        $posts = array_values($posts);
        
        $reasonName = "not" . $reason;
        
        $postSave;
        
        for ($v=0; $v < count($posts); $v++) {
            if ($posts[$v]->id == $id) {
                $postSave = $v;
            }
        }
        
        $postWasChecked = $posts[$postSave]->$reasonName;
        
        if($reason == "consent") $postWasChecked = false;
        
        if ($postWasChecked != true) {
    
        $posts[$postSave]->hidden = true;
        $userId = $posts[$postSave]->user;
    
        $json = json_encode($posts);
        Store::save('posts', json_decode($json)); //generate json file
        
        $locationFlag = "flags.json";
            
            if (Store::has('flags')) {
                
                $jsonDataFlag = json_encode(Store::all('flags'));
                
                $jsonArrayFlag = json_decode($jsonDataFlag);
                
                $flagID = $jsonArrayFlag[count($jsonArrayFlag)-1]->id + 1;
                
                $userNotExists = true;
                
                $newFlag = Array (
                    "id" => $flagID,
                    "postID" => $postSave,
                    "reason" => $reason,
                    "postUser" => $userId,
                    "user" => $uID,
                );
                    
                array_push($jsonArrayFlag, $newFlag);
                
            } else {
                $flagID = 0;
                
                if (isset($_POST["email"])) {
                    $jsonArrayFlag = Array (
                        "0" => Array (
                            "id" => $flagID,
                            "postID" => $postSave,
                            "reason" => $reason,
                            "postUser" => $userId,
                            "user" => $uID,
                        )
                    );
                } else {
                    $jsonArrayFlag = Array (
                        "0" => Array (
                            "id" => $flagID,
                            "postID" => $postSave,
                            "reason" => $reason,
                            "postUser" => $userId,
                            "user" => $uID,
                        )
                    );
                }
            }
        
            // encode array to json
            $jsonFlag = json_encode($jsonArrayFlag);
            
            if (!$emailProblem) {
                Store::save('flags', json_decode($jsonFlag));
                $response = 1;   
                sendMessage("Alert! $uName just flagged a post! click this link to review it: https://geocam.app/admin/review <@&984817096171061289>");   
                logAction($uName . " (user id " . $uID . ") flagged post #" . $id . " for " . $reason);
            } else {
                $response = 0;
            }
            
            } else {
                $response = "alreadyChecked";
            }
        
        }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        
    
} else {
    $response = 0;
}

echo $response;



?>