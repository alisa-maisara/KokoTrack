<?php
session_start();
require_once 'db_conn.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_items'])) {
    
    $sourceType = $_POST['source_type'] ?? ''; // 'COCURRICULUM' or 'EXTRACURRICULUM'
    $itemId     = intval($_POST['item_id'] ?? 0);

    if ($itemId <= 0) {
        die("Invalid ID.");
    }

    $conn->begin_transaction();

    try {
        if ($sourceType === 'EXTRACURRICULUM') {
            // Fetch certificate path to unlink physical file
            $stmtFile = $conn->prepare("SELECT cert_name FROM CERTIFICATE WHERE extra_score_id = ?");
            $stmtFile->bind_param("i", $itemId);
            $stmtFile->execute();
            $res = $stmtFile->get_result();
            while ($row = $res->fetch_assoc()) {
                if (!empty($row['cert_name']) && file_exists($row['cert_name'])) {
                    unlink($row['cert_name']); // Delete file from server
                }
            }

            // Delete records
            $conn->query("DELETE FROM CERTIFICATE WHERE extra_score_id = $itemId");
            $conn->query("DELETE FROM EXTRACURRICULUM WHERE extra_score_id = $itemId");

        } elseif ($sourceType === 'COCURRICULUM') {
            // Fetch certificate path to unlink physical file
            $stmtFile = $conn->prepare("SELECT cert_name FROM CERTIFICATE WHERE cocu_id = ?");
            $stmtFile->bind_param("i", $itemId);
            $stmtFile->execute();
            $res = $stmtFile->get_result();
            while ($row = $res->fetch_assoc()) {
                if (!empty($row['cert_name']) && file_exists($row['cert_name'])) {
                    unlink($row['cert_name']);
                }
            }

            // Delete child and parent records
            $conn->query("DELETE FROM CERTIFICATE WHERE cocu_id = $itemId");
            $conn->query("DELETE FROM PARTICIPATION WHERE cocurriculum_id = $itemId");
            $conn->query("DELETE FROM ACHIEVEMENT WHERE cocurriculum_id = $itemId");
            $conn->query("DELETE FROM COCURRICULUM WHERE cocurriculum_id = $itemId");
        }

        $conn->commit();
        header("Location: student-submission.php?msg=deleted");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        die("Error deleting submission: " . $e->getMessage());
    }
}