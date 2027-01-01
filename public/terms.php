<?php
require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Terms and Conditions';
$aside = [
    'heading' => 'Terms and Conditions',
    'lead'    => 'The rules for using Nexa.',
    'foot'    => '<a href="javascript:history.back()">&larr; Back</a>',
];
$authWidth = 1040;
include VIEWS_PATH . '/layout/auth-start.php';
?>
              <h2 class="pf-title">Terms and Conditions</h2>
              <p class="text-muted">Initial draft. Adjust the content to your organization's rules before real use.</p>
              <ol class="mb-0">
                <li class="mb-2">You register with accurate information and are responsible for the security of your account and password.</li>
                <li class="mb-2">Account data (name, address, phone number, photo) is used for membership purposes and can only be viewed by portal administrators according to their role.</li>
                <li class="mb-2">You may update your profile or delete your account at any time from the Profile page.</li>
                <li>Administrators may deactivate accounts that misuse the portal.</li>
              </ol>
              <a href="javascript:history.back()" class="btn btn-outline-secondary mt-4 d-md-none">Back</a>
<?php include VIEWS_PATH . '/layout/auth-end.php';
