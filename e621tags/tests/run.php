<?php

declare(strict_types=1);

/**
 * Master test runner for the e621Tags test scripts.
 *
 * Each test is executed in its own PHP process so individual tests can
 * also be run directly and failures remain isolated.
 *
 * Run all master tests from the app directory with:
 *
 *     php tests/run.php
 *
 * Run selected tests by passing their filenames, for example:
 *
 *     php tests/run.php filename_parser_test.php queue_test.php
 */

$availableTests = [
    'filename_parser_test.php',
    'source_paths_test.php',
    'e621_tag_parser_test.php',
    'e6ai_tag_parser_test.php',
    'api_rate_limiter_test.php',
    'api_client_test.php',
    'api_update_job_test.php',
    'post_tag_job_test.php',
    'scan_source_folders_test.php',
    'config_test.php',
    'settings_controller_test.php',
    'queue_test.php',
    'job_rename_test.php',
    'issue_trash_test.php',
    'issue_recheck_test.php',
    'file_tag_update_test.php',
    'file_tag_service_test.php',
    'db_test.php',
    'db_refresh_test.php',
    'issue_db_test.php',
    'db_validation_test.php',
];

$requestedTests = array_slice($argv, 1);

if ($requestedTests === []) {
    $tests = $availableTests;
} else {
    $tests = [];

    foreach ($requestedTests as $requestedTest) {
        if (!in_array($requestedTest, $availableTests, true)) {
            echo "Unknown test: {$requestedTest}\n";
            echo "Available tests:\n";

            foreach ($availableTests as $availableTest) {
                echo "  {$availableTest}\n";
            }

            exit(1);
        }

        if (!in_array($requestedTest, $tests, true)) {
            $tests[] = $requestedTest;
        }
    }
}

$total = count($tests);
$passed = 0;
$failed = 0;

foreach ($tests as $test) {
    $path = __DIR__ . '/' . $test;

    echo "====================================\n";
    echo " {$test}\n";
    echo "====================================\n";

    if (!is_file($path)) {
        echo "[FAIL] Test file does not exist.\n\n";
        $failed++;
        continue;
    }

    $output = [];
    $exitCode = 0;

    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    exec($command, $output, $exitCode);

    foreach ($output as $line) {
        echo $line . "\n";
    }

    if ($exitCode === 0) {
        $passed++;
        echo "[PASS] {$test}\n\n";
    } else {
        $failed++;
        echo "[FAIL] {$test} (exit code {$exitCode})\n\n";
    }
}

echo "====================================\n";
echo " Tests: {$total}\n";
echo " Passed: {$passed}\n";
echo " Failed: {$failed}\n";
echo "====================================\n";

if ($failed > 0) {
    echo "TEST SUITE FAILED\n";
    exit(1);
}

echo "ALL TESTS PASSED\n";
