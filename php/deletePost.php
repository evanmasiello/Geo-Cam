<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";





if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["pass"]) and isset($_POST["postId"])) {
    
        $postId = $_POST["postId"];
        
        
        
            
        
        try {
        
        
        $session = $_POST["session"];
        
        $sessions = Store::all('sessions');
        
        $sessionHash = hash("sha256", $session, false);
        
        //$newUname = htmlspecialchars($_POST["newName"]);
        
        $validSession = false;
        
        //do shit to make sure that files are stored with good error messages
        //verify mail is unique and proper
        //save new user info and resent verification state
        
        $users = Store::all('users');
        
        
        for ($r=0; $r < count($sessions); $r++) {
            if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
                $uID = $sessions[$r]->userId;
        
                for ($m=0; $m < count($users); $m++) {
                    if ($users[$m]->id == $uID and verifyPassword($_POST["pass"], $users[$m]->pass)) {
                        $validSession = true;
                        $userIdSave = $m;
                    }
                }
                
            }
        }
        
        if ($validSession) {
            
            //$nameUsed = false;
            
            //$users = Store::all('users');
                        
                        $posts = Store::all('posts');
                        
                        $deleteValid = false;
                        
                        $savePostId;
                        
                        $postFound = false;
                        for ($x=0; $x < count($posts) && !$postFound; $x++) {
                            if ($posts[$x]->id == $postId) {
                                $postFound = true;
                                if ($posts[$x]->user != $uID) {
                                    $response = "notYourPost";
                                } else if (($posts[$x]->hidden ?? false) != true) {
                                    $posts[$x]->hidden = true;
                                    for ($uc=0; $uc < count($users); $uc++) {
                                        if ($users[$uc]->id == $posts[$x]->user && $users[$uc]->postCount != null) {
                                            $users[$uc]->postCount = max(0, intval($users[$uc]->postCount) - 1);
                                        }
                                    }
                                    $deleteValid = true;
                                    $savePostId = $posts[$x]->id;
                                    $saveImage = ($posts[$x]->image ?? null) ?: ('post' . $posts[$x]->id . '.png');
                                }
                            }
                        }
                        
                        if ($deleteValid && Store::save('posts', $posts) and Store::save('users', $users)) {
                            $response = 1;
                            sendMessage("Whoops! " . $users[$userIdSave]->user . " just deleted a post! They've now made " . $users[$userIdSave]->postCount . " posts");
                            chmod("../posts/" . $saveImage, 0640);
                            logAction($users[$userIdSave]->user . " (user id " . $users[$userIdSave]->id . ") just deleted post #" . $savePostId . " They've now made " . $users[$userIdSave]->postCount . " posts");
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