import { test, expect } from '@playwright/test';

// The e2e stack turns email off through LB_EMAIL_ENABLED, so the email switch
// is locked and the settings that need it are disabled with a hint.
test.describe('configuration page requirements', () => {
  test('disables a setting whose requirement is not met and says why', async ({ page }) => {
    await page.goto('admin/manage_configuration.php');

    const emailSwitch = page.locator('[data-config-key="email.enabled"] input');
    await expect(emailSwitch.first()).toBeDisabled();

    const notification = page.locator('[data-config-key="reservation.notify.application.admin.add"]');
    await expect(notification.locator('input').first()).toBeDisabled();
    await expect(notification.locator('.config-requires-hint')).toContainText('Enable Email: True');
    await expect(page.locator('[data-config-key="phpmailer.smtp.host"] .config-requires-hint')).toContainText(
      'PHPMailer Mailer: smtp, Enable Email: True'
    );

    // A chained requirement: SMTP settings need the mailer, which needs email.
    const smtpHost = page.locator('[data-config-key="phpmailer.smtp.host"]');
    await expect(smtpHost.locator('input')).toBeDisabled();

    // A setting without requirements stays editable.
    await expect(page.locator('[data-config-key="app.title"] input')).toBeEnabled();
  });
});
