<?php

declare(strict_types=1);

/*
| What a reporter reads about their own report. Staff notes and who handled
| it are never part of these texts.
*/
return [
    'status' => [
        'pending' => 'Received, waiting for review',
        'reviewed' => 'Reviewed by our team',
        'actioned' => 'Action was taken',
        'dismissed' => 'Reviewed, no violation found',
    ],
];
