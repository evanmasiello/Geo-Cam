<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$response = 0;

if(isset($_POST["id"]) and isset($_POST["commentId"]) and isset($_POST["session"]) and Store::has('sessions')) {
    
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
        $commentId = $_POST["commentId"];
        
        
        $reason = $_POST["reason"];
        $filename = "../posts/posts.json";
        $posts = Store::all('posts');
    
        $posts = array_values($posts);
        
        $reasonName = "not" . $reason;
        
        $commentSave;
        
        for ($v=0; $v < count($posts); $v++) {
            if ($posts[$v]->id == $id) {
                $postSave = $v;
                
                if (isset($posts[$v]->comments) && $posts[$v]->comments != null) {
                    $commentArr = json_decode($posts[$v]->comments);
                    for ($m=0; $m < count($commentArr); $m++) {
                        if ($commentArr[$m]->id == $commentId) {
                            $commentSave = $m;
                            $postSave = $v;
                        }
                    }
                }
            }
        }
        
        $commWasChecked = $commentArr[$commentSave]->$reasonName;
        
            if ($commWasChecked != true) {
        
                $commentArr[$commentSave]->hidden = true;
                $userId = $commentArr[$commentSave]->user;
                $comment = $commentArr[$commentSave]->comment;
                $posts[$postSave]->comments = json_encode($commentArr);
                $commentID = $_POST["commentId"];
            
                $json = json_encode($posts);
                
                if (Store::save('posts', json_decode($json))) {
            
                $locationFlag = "commentFlags.json";
                
                if (Store::has('commentFlags')) {
                    
                    $jsonDataFlag = json_encode(Store::all('commentFlags'));
                    
                    $jsonArrayFlag = json_decode($jsonDataFlag);
                    
                    $flagID = $jsonArrayFlag[count($jsonArrayFlag)-1]->id + 1;
                    
                    $userNotExists = true;
                    
                    $newFlag = Array (
                        "id" => $flagID,
                        "postID" => $postSave,
                        "commentID" => $commentID,
                        "reason" => $reason,
                        "commentUser" => $userId,
                        "comment" => $comment,
                        "user" => $uID,
                    );
                        
                    array_push($jsonArrayFlag, $newFlag);
                    
                } else {
                    $flagID = 0;
                    
                    $jsonArrayFlag = Array (
                            "0" => Array (
                            "id" => $flagID,
                            "postID" => $postSave,
                            "commentID" => $commentID,
                            "reason" => $reason,
                            "commentUser" => $userId,
                            "comment" => $comment,
                            "user" => $uID,
                        )
                    );
                }
                
                // encode array to json
                $jsonFlag = json_encode($jsonArrayFlag);
                
                if (!$emailProblem) {
                    Store::save('commentFlags', json_decode($jsonFlag));
                    $response = 1;   
                    sendMessage("Alert! $uName just flagged a comment! click this link to review it: https://geocam.app/admin/reviewComment <@&984817096171061289>");   
                    logAction($uName . " (user id " . $uID . ") flagged comment #" . $id . " on post #$postSave for " . $reason);
                } else {
                    $response = 0;
                }
            } else {
                $response = 0;
            }
            
        } else {
            $response = "alreadyChecked";
        }
            
        } else {
            $response = 0;
        }
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        
    
} else {
    $response = 0;
}

echo $response;



?>