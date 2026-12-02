<?php
// Advanced individual assignment: AWS Systems Manager Parameter Store integration.
// Uses the EC2 instance role via AWS CLI's default credential provider chain.
// No AWS access keys are stored in this application.

function mail_delay_config(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $fallback = max(0.0, min(10.0, (float) config('MAIL_DELAY_SECONDS', '3')));
    $parameter = config('SSM_MAIL_DELAY_PARAMETER');
    if ($parameter === null) {
        return $cached = ['seconds' => $fallback, 'source' => 'environment', 'status' => 'disabled'];
    }

    // Bound the time spent waiting for a broken AWS service/network.
    $region = config('AWS_REGION', 'eu-central-1');
    if (!preg_match('/^[a-z]{2}-[a-z]+-[0-9]$/', $region)) {
        error_log('SSM: invalid AWS region');
        return $cached = ['seconds' => $fallback, 'source' => 'environment fallback', 'status' => 'error'];
    }
    $command = 'timeout 4s aws ssm get-parameter --name ' . escapeshellarg($parameter)
        . ' --region ' . escapeshellarg($region)
        . ' --query Parameter.Value --output text 2>&1';
    $lines = [];
    $exitCode = 0;
    exec($command, $lines, $exitCode);
    $value = trim(implode("\n", $lines));

    if ($exitCode === 0 && is_numeric($value) && (float) $value >= 0 && (float) $value <= 10) {
        return $cached = ['seconds' => (float) $value, 'source' => 'AWS Parameter Store', 'status' => 'ok'];
    }

    // A failed optional integration must not break capsules or notifications.
    error_log('SSM configuration unavailable: ' . substr($value, 0, 500));
    return $cached = ['seconds' => $fallback, 'source' => 'environment fallback', 'status' => 'error'];
}
