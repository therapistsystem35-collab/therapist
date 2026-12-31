<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'redis'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis",
    |          "deferred", "background", "failover", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
            // Prefer true so jobs enqueued inside DB::transaction only run after commit.
            'after_commit' => true,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            'block_for' => 0,
            'after_commit' => true,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => true,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 90),
            'block_for' => null,
            'after_commit' => true,
        ],

        // Dedicated connection for long-running jobs (e.g. GenerateTherapistExportJob).
        // retry_after must stay comfortably above the job's own $timeout, or the
        // Redis queue driver will consider the reservation expired and re-dispatch
        // the job while the original attempt is still running. Kept separate from
        // the 'redis' connection's retry_after (90s) so this does not affect the
        // reservation window of every other job on the default queue.
        'exports' => [
            // In tests (EXPORTS_QUEUE_DRIVER=sync) run inline — CI has no Redis.
            'driver' => env('EXPORTS_QUEUE_DRIVER', 'redis'),
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'exports',
            'retry_after' => (int) env('EXPORTS_QUEUE_RETRY_AFTER', 2400),
            'block_for' => null,
            'after_commit' => true,
        ],

        // Jobs that may run past the 'redis' connection's 90 s retry_after but must not wait behind a 30 minute
        // export: the case brief, the booking sweeps, the exercise library chunks, the notification fan out and
        // the monthly report. On 'redis' a second worker took such a job back at 90 s while it was still running.
        // retry_after stays above the longest $timeout on it (600 s). Its own worker in docker/queue-workers.sh; the
        // exercise library chunks use the 'long-bulk' queue name on this connection, with a worker of their own.
        'long' => [
            // In tests (LONG_QUEUE_DRIVER=sync) run inline — CI has no Redis.
            'driver' => env('LONG_QUEUE_DRIVER', 'redis'),
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'long',
            'retry_after' => (int) env('LONG_QUEUE_RETRY_AFTER', 720),
            'block_for' => null,
            'after_commit' => true,
        ],

        'deferred' => [
            'driver' => 'deferred',
        ],

        'background' => [
            'driver' => 'background',
        ],

        'failover' => [
            'driver' => 'failover',
            'connections' => [
                'database',
                'deferred',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'failed_jobs',
    ],

];
