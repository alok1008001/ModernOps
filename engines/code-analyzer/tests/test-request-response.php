<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Routes\RequestResponseAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/request-response-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new RequestResponseAnalyzer();

    $scan = $scanner->scan($root);

    $contracts = [];

    $summary = [
        'total_contracts' => 0,
        'request_inputs' => 0,
        'validation_fields' => 0,
        'response_candidates' => 0,
        'json_responses' => 0,
        'redirects' => 0,
        'views' => 0,
    ];

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $contracts = array_merge(
            $contracts,
            $result['contracts']
        );

        foreach ($result['summary'] as $key => $value) {
            $summary[$key] += $value;
        }

        unset($ast);
    }

    $expected = [
        'total_contracts' => 9,
        'request_inputs' => 12,
        'validation_fields' => 5,
        'response_candidates' => 8,
        'json_responses' => 5,
        'redirects' => 2,
        'views' => 1,
    ];

    if (
        count($scan['files']) !== 3 ||
        count($scan['skipped']) !== 0 ||
        $summary !== $expected
    ) {
        throw new RuntimeException(
            'Contract summary validation failed: '
            . json_encode($summary)
        );
    }

    $emailValidation = false;
    $createdResponse = false;
    $defaultStatus = false;
    $unauthorizedResponse = false;
    $fileUpload = false;
    $dynamicField = false;
    $ci4Status = false;
    $viewDetected = false;

    foreach ($contracts as $contract) {
        if (
            $contract['runtime_confirmed'] !== false ||
            $contract['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Contract evidence validation failed.'
            );
        }

        foreach ($contract['inputs'] as $input) {
            if (
                $input['field'] === 'resume' &&
                $input['source'] === 'file'
            ) {
                $fileUpload = true;
            }

            if (
                $contract['method'] === 'dynamicInput' &&
                $input['field'] === null
            ) {
                $dynamicField = true;
            }
        }

        foreach ($contract['validation'] as $field) {
            if (
                $field['field'] === 'email' &&
                $field['rules'] === [
                    'required',
                    'email',
                    'max:255',
                ] &&
                $field['required_rule_detected'] === true
            ) {
                $emailValidation = true;
            }
        }

        foreach ($contract['responses'] as $response) {
            if (
                $response['runtime_confirmed'] !== false ||
                $response['evidence']['start_line'] < 1
            ) {
                throw new RuntimeException(
                    'Response evidence validation failed.'
                );
            }

            if (
                $contract['method'] === 'store' &&
                $response['type'] === 'json' &&
                $response['status_code'] === 201
            ) {
                $names = array_column(
                    $response['payload_fields'],
                    'name'
                );

                if ($names === [
                    'success',
                    'message',
                    'data',
                ]) {
                    $createdResponse = true;
                }
            }

            if (
                $contract['method'] === 'index' &&
                $response['status_code'] === 200
            ) {
                $defaultStatus = true;
            }

            if (
                $contract['method'] === 'create' &&
                $response['status_code'] === 201
            ) {
                $ci4Status = true;
            }

            if (
                $contract['method'] === 'login' &&
                $response['status_code'] === 401
            ) {
                $unauthorizedResponse = true;
            }

            if (
                $response['type'] === 'view' &&
                $response['target'] === 'dashboard'
            ) {
                $viewDetected = true;
            }
        }
    }

    if (
        !$emailValidation ||
        !$createdResponse ||
        !$defaultStatus ||
        !$unauthorizedResponse ||
        !$fileUpload ||
        !$dynamicField ||
        !$ci4Status ||
        !$viewDetected
    ) {
        throw new RuntimeException(
            'Contract detail validation failed.'
        );
    }

    echo json_encode([
        'summary' => $summary,
        'contracts' => $contracts,
    ], JSON_PRETTY_PRINT |
       JSON_UNESCAPED_SLASHES |
       JSON_THROW_ON_ERROR) . PHP_EOL;

    echo PHP_EOL;

    echo "Request input detection: PASSED" . PHP_EOL;
    echo "Validation rule detection: PASSED" . PHP_EOL;
    echo "JSON response detection: PASSED" . PHP_EOL;
    echo "HTTP status detection: PASSED" . PHP_EOL;
    echo "CodeIgniter response detection: PASSED" . PHP_EOL;
    echo "File upload detection: PASSED" . PHP_EOL;
    echo "Legacy PHP input detection: PASSED" . PHP_EOL;
    echo "Dynamic input handling: PASSED" . PHP_EOL;
    echo "View and redirect detection: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Request response intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Contract test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
