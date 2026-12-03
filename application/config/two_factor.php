<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Google Authenticator (TOTP) two-factor authentication
|--------------------------------------------------------------------------
| See docs/api/two-factor-authentication.md.
*/

$twoFactorEnv = static function (string $name, string $default = ''): string {
    $value = getenv($name);
    if ($value === false && isset($_ENV[$name])) {
        $value = $_ENV[$name];
    }
    if ($value === false && isset($_SERVER[$name])) {
        $value = $_SERVER[$name];
    }

    return is_string($value) && trim($value) !== '' ? trim($value) : $default;
};

// Name shown above the account in the Google Authenticator app.
$config['issuer'] = $twoFactorEnv('TWO_FACTOR_ISSUER', 'Easy ERP');

// false (default): protected actions only ask for a code once the school
// admin has enabled 2FA. true: protected actions are refused outright until
// the school admin enables 2FA.
$config['enforce_protected_actions'] = filter_var(
    $twoFactorEnv('TWO_FACTOR_ENFORCE', 'false'),
    FILTER_VALIDATE_BOOLEAN
);

// Request header carrying the 6-digit code for protected actions.
$config['otp_header'] = 'X-OTP-Code';

// Accept codes from +/- this many 30-second windows (clock drift).
$config['window'] = 1;

// Lock verification after this many consecutive wrong codes.
$config['max_failed_attempts'] = 5;
$config['lockout_minutes'] = 15;

// Lifetime of the temporary token returned by a password login when 2FA is on.
$config['login_challenge_ttl'] = 300;

// Pending secret from /setup must be confirmed within this many minutes.
$config['setup_ttl_minutes'] = 15;

$config['recovery_code_count'] = 8;

/*
| Controller => methods that require a valid Google Authenticator code
| (header X-OTP-Code). Matching is case-insensitive. Every fees-related
| modify/delete endpoint is listed here. An entry "method:VERB" protects the
| method only for that HTTP verb (for REST routes sharing one method).
*/
$config['protected_actions'] = array(
    // api/branchapi/FeesCollection/*
    'FeesCollection' => array(
        'editfeesType',
        'deletefeesType',
        'editfeesMaster',
        'deletefeesMaster',
        'editfeesdiscount',
        'deletefeesdiscount',
        'editfeesgroup',
        'deletefeesgroup',
    ),
    // api/fess_managment/FessStatement/*
    'FessStatement' => array(
        'editFine',
        'deleteFine',
        'editEmiReceipt',
        'editPreviousDue',
        'editFeesReceipt',
    ),
    // api/hostel/HostelFee/*
    'HostelFee' => array(
        'editReceipt',
    ),
    // api/branchapi/GeneralSettings/*
    'GeneralSettings' => array(
        'updatelatefine',
    ),
    // api/accounting/vouchers/{id} (DELETE) -> api/accounts/VoucherEntry/voucher;
    // 'delete' covers the direct api/accounts/VoucherEntry/delete/{id} URL.
    'VoucherEntry' => array(
        'voucher:DELETE',
        'delete',
    ),
);

unset($twoFactorEnv);
