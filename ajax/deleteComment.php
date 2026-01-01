<?php
session_start();
require_once("../assets/includes/config.php");
if (!isset($_POST['commentId']) || !is_numeric($_POST['commentId'])) {
    echo json_encode(['status'=>'error']);
    exit();
}
$commentId = intval($_POST['commentId']);
$query = $con->prepare("DELETE FROM comments WHERE id=:id");
$query->bindParam(":id", $commentId, PDO::PARAM_INT);
$query->execute();
echo json_encode(['status'=>'success']);
?>
