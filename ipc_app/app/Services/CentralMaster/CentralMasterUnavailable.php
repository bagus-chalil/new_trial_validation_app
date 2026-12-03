<?php

namespace App\Services\CentralMaster;

use RuntimeException;

/** The central master (Trial Validation) could not be reached or rejected the write; nothing was saved. */
class CentralMasterUnavailable extends RuntimeException {}
