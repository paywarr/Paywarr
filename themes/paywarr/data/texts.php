<?php

// The shared texts, "paywarr-theme::home.*": Paymenter 1.5.9 does not register theme translations on its own.
// A page that uses them without other data: @php(require base_path('themes/paywarr/data/texts.php'))
app('translator')->addNamespace('paywarr-theme', base_path('themes/paywarr/lang'));
