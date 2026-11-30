<?php

/*
|--------------------------------------------------------------------------
| Community Service Hours Tracker business settings
|--------------------------------------------------------------------------
*/

return [

    // Hours a student must have approved to complete the requirement.
    // Confirm the real figure with the coordinator before UAT.
    'required_hours' => (float) env('REQUIRED_SERVICE_HOURS', 40),

];
