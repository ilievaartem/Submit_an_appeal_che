<?php

Route::post('/', [\Backend\Controllers\DiiaSign::class, 'onReceiveSignedDocument']);