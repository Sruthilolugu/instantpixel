<?php
session_start();
require_once("../assets/includes/config.php");
require_once("../assets/includes/classes/user.php");
require_once("../assets/includes/classes/comment.php");
header('Content-Type: application/json; charset=utf-8');

ob_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

function checkToxicityAPI($commentText) {
    $url = "http://127.0.0.1:5050/api/toxicity_check"; // Flask API endpoint
    $data = ["text" => $commentText];
    $options = [
        'http' => [
            'header'  => "Content-type: application/json\r\n",
            'method'  => 'POST',
            'content' => json_encode($data),
            'timeout' => 2
        ]
    ];
    $context  = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    if ($result === FALSE) { 
        error_log('Failed to call toxicity API');
        return false; 
    }
    $response = json_decode($result, true);
    error_log('Toxicity response: ' . print_r($response, true));
    return !empty($response['is_toxic']);
}

try {
    if (empty($_POST['commentText']) || empty($_POST['postedBy']) || empty($_POST['videoId'])) {
        error_log('Missing required POST fields: ' . print_r($_POST, true));
        throw new Exception("Missing required fields.");
    }

    $userLoggedInObj = new user($con, $_SESSION["userLoggedIn"]);
    $postedBy = htmlspecialchars(strip_tags($_POST['postedBy']));
    $videoId = intval($_POST['videoId']);
    $responseTo = isset($_POST['responseTo']) ? intval($_POST['responseTo']) : 0;
    $commentText = htmlspecialchars(strip_tags($_POST['commentText']));

    error_log("Incoming comment: postedBy=$postedBy, videoId=$videoId, responseTo=$responseTo, commentText=$commentText");

    $query = $con->prepare("INSERT INTO comments(postedBy, videoId, responseTo, body, datePosted)
                            VALUES(:postedBy, :videoId, :responseTo, :body, NOW())");
    $query->bindParam(":postedBy", $postedBy);
    $query->bindParam(":videoId", $videoId, PDO::PARAM_INT);
    $query->bindParam(":responseTo", $responseTo, PDO::PARAM_INT);
    $query->bindParam(":body", $commentText);

    if (!$query->execute()) {
        $errorInfo = $query->errorInfo();
        error_log("SQL Insert Error (comments): " . print_r($errorInfo, true));
        echo json_encode(['status' => 'error', 'message' => $errorInfo[2]]);
        exit();
    }

    $commentId = $con->lastInsertId();

    error_log("Inserted commentId=$commentId for possible toxicity check");

    if (checkToxicityAPI($commentText)) {
        error_log("Toxic comment flagged: $commentText");

        $dateQuery = $con->prepare("SELECT datePosted FROM comments WHERE id=:id");
        $dateQuery->bindParam(":id", $commentId, PDO::PARAM_INT);
        $dateQuery->execute();
        $dateResult = $dateQuery->fetch(PDO::FETCH_ASSOC);
        $datePosted = $dateResult ? $dateResult['datePosted'] : date('Y-m-d H:i:s');

        error_log("Archiving: originalCommentId=$commentId, postedBy=$postedBy, videoId=$videoId, responseTo=$responseTo, body=$commentText, datePosted=$datePosted");

        $insertDeleted = $con->prepare("
            INSERT INTO deleted_comments (originalCommentId, postedBy, videoId, responseTo, body, datePosted)
            VALUES (:originalCommentId, :postedBy, :videoId, :responseTo, :body, :datePosted)
        ");
        $insertDeleted->bindParam(":originalCommentId", $commentId);
        $insertDeleted->bindParam(":postedBy", $postedBy);
        $insertDeleted->bindParam(":videoId", $videoId);
        $insertDeleted->bindParam(":responseTo", $responseTo);
        $insertDeleted->bindParam(":body", $commentText);
        $insertDeleted->bindParam(":datePosted", $datePosted);

        if (!$insertDeleted->execute()) {
            $errorInfo = $insertDeleted->errorInfo();
            error_log("SQL Insert Error (deleted_comments): " . print_r($errorInfo, true));
            echo json_encode([
                'status' => 'error',
                'message' => 'Archiving to deleted_comments failed: ' . $errorInfo[2]
            ]);
            exit();
        }

        $delQuery = $con->prepare("DELETE FROM comments WHERE id=:id");
        $delQuery->bindParam(":id", $commentId, PDO::PARAM_INT);
        $delQuery->execute();

        ob_clean();
        echo json_encode([
            'status' => 'deleted',
            'message' => 'Comment was deleted due to inappropriate content.',
            'commentId' => $commentId
        ]);
        exit();
    }

    $newComment = new comment($con, $commentId, $userLoggedInObj, $videoId);
    ob_clean();
    echo json_encode([
        'status' => 'success',
        'commentHtml' => $newComment->create(),
        'commentId' => $commentId
    ]);

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    error_log("[Exception] " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
