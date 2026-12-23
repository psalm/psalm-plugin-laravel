<?php declare(strict_types=1);

// now() returns Carbon, not mixed
$_now = now();
                                                                 

// now() accepts a timezone string
$_nowTz = now('UTC'); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_now);
                                                                   

// now() accepts a DateTimeZone object
$_nowDtz = now(new \DateTimeZone('UTC')); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_nowTz);
                                                                    

// today() returns Carbon, not mixed
$_today = today(); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_nowDtz);
                                                                   

// today() accepts a timezone string
$_todayTz = today('UTC'); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_today);
                                                                     

// today() accepts a DateTimeZone object
$_todayDtz = today(new \DateTimeZone('UTC')); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_todayTz);
                                                                       \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_todayDtz);
?>
