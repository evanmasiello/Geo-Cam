<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");


$posts = json_decode(file_get_contents("../posts/posts.json"));

for ($i=0; $i < count($posts); $i++) {
    if ($posts[$i]->hidden == true) {
        $imageName = ($posts[$i]->image ?? null) ?: ('post' . $posts[$i]->id . '.png');
        chmod("../posts/" . $imageName, 0640);
    }
}

?>