const { test, expect } = require('@playwright/test');
const crypto = require('crypto');

const BOX = '#cmb2_integration_tests_date_formats';
const BOX_ID = 'cmb2_integration_tests_date_formats';

async function restNonce(page) {
  const response = await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce');
  expect(response.status()).toBe(200);
  return (await response.text()).trim();
}

async function createDraftPage(page, nonce) {
  const title = `save-translated-dates-spec-${crypto.randomUUID()}`;
  const response = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce },
    data: { title, status: 'draft' },
  });
  expect(response.status()).toBe(201);
  return { id: (await response.json()).id, title };
}

async function deletePage(page, nonce, id) {
  // A failed cleanup must never hide the real failure.
  await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, {
    headers: { 'X-WP-Nonce': nonce },
  }).catch(() => {});
}

function fieldRoute(id, fieldId) {
  return `/wp-json/cmb2/v1/boxes/${BOX_ID}/fields/${fieldId}?object_id=${id}&object_type=post`;
}

async function readField(page, nonce, id, fieldId) {
  const response = await page.request.get(fieldRoute(id, fieldId), {
    headers: { 'X-WP-Nonce': nonce },
  });
  expect(response.status()).toBe(200);
  const json = await response.json();
  return String(json.value ?? '');
}

async function writeField(page, nonce, id, fieldId, value) {
  return page.request.post(fieldRoute(id, fieldId), {
    headers: { 'X-WP-Nonce': nonce },
    data: { value },
  });
}

async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(page.locator(BOX)).toBeVisible();
}

async function fillField(locator, value) {
  await locator.fill(value);
  // Close the jQuery UI picker so it cannot cover the next input.
  await locator.press('Escape');
}

async function saveDraft(page) {
  await expect(page.locator('#message')).toHaveCount(0);
  await expect(page.locator('#save-post')).not.toHaveClass(/disabled/);
  await page.locator('#save-post').click();
  await expect(page.locator('#message')).toBeVisible();
}

async function pagesListRow(page, id, title) {
  await page.goto(`/wp-admin/edit.php?post_type=page&post_status=draft&s=${encodeURIComponent(title)}`);
  return page.locator(`tr#post-${id}`);
}

/**
 * Fields with a day-first date_format (d/m/Y) must save and re-display the date
 * that was entered, without dropping a day over 12 or swapping day and month.
 * Other formats and REST timestamps keep their existing behavior.
 */
test.describe('CMB2 day-first date formats', () => {
  test('Date-and-time field saves a day over 12', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id } = await createDraftPage(page, nonce);
    try {
      await openEditor(page, id);
      const box = page.locator(BOX);
      await fillField(box.locator('#dmy_datetime_date'), '25/12/2026');
      await fillField(box.locator('#dmy_datetime_time'), '22:30');
      await saveDraft(page);

      await openEditor(page, id);
      await expect(box.locator('#dmy_datetime_date')).toHaveValue('25/12/2026');
      await expect(box.locator('#dmy_datetime_time')).toHaveValue('22:30');
      await expect.poll(() => readField(page, nonce, id, 'dmy_datetime')).toBe('1798237800');
    } finally {
      await deletePage(page, nonce, id);
    }
  });

  test('Day-first dates keep day and month in order across two saves', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id } = await createDraftPage(page, nonce);
    try {
      await openEditor(page, id);
      const box = page.locator(BOX);
      await fillField(box.locator('#dmy_text_date'), '05/12/2026');
      await fillField(box.locator('#dmy_datetime_date'), '05/12/2026');
      await fillField(box.locator('#dmy_datetime_time'), '08:15');
      await saveDraft(page);

      for (let save = 1; save <= 2; save++) {
        await openEditor(page, id);
        await expect(box.locator('#dmy_text_date')).toHaveValue('05/12/2026');
        await expect(box.locator('#dmy_datetime_date')).toHaveValue('05/12/2026');
        await expect(box.locator('#dmy_datetime_time')).toHaveValue('08:15');
        await expect.poll(() => readField(page, nonce, id, 'dmy_datetime')).toBe('1796458500');

        if (save === 1) {
          // Save again without edits; nothing may flip.
          await saveDraft(page);
        }
      }
    } finally {
      await deletePage(page, nonce, id);
    }
  });

  test('Date-only field shows its saved value on the edit screen and in the list column', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id, title } = await createDraftPage(page, nonce);
    try {
      await openEditor(page, id);
      const box = page.locator(BOX);
      await fillField(box.locator('#dmy_text_date'), '25/12/2026');
      await saveDraft(page);

      await openEditor(page, id);
      await expect(box.locator('#dmy_text_date')).toHaveValue('25/12/2026');
      await expect.poll(() => readField(page, nonce, id, 'dmy_text_date')).toBe('25/12/2026');

      const row = await pagesListRow(page, id, title);
      await expect(row.locator('td.column-dmy_text_date')).toHaveText('25/12/2026');
    } finally {
      await deletePage(page, nonce, id);
    }
  });

  test('A date picked from the Brazilian Portuguese picker is saved as picked', async ({ page, baseURL }) => {
    const nonce = await restNonce(page);
    const { id } = await createDraftPage(page, nonce);
    try {
      await page.context().addCookies([{ name: 'cmb2_e2e_locale', value: 'pt_BR', url: baseURL }]);
      await openEditor(page, id);
      const box = page.locator(BOX);
      const picker = page.locator('#ui-datepicker-div');

      for (const selector of ['#dmy_datetime_date', '#dmy_text_date']) {
        const input = box.locator(selector);
        // The picker reads the field when it opens, so it opens on December 2026.
        await input.evaluate((el) => { el.value = '01/12/2026'; });
        await input.click();
        await expect(picker.locator('select.ui-datepicker-month')).toHaveValue('11');
        await expect(picker.locator('select.ui-datepicker-month option:checked')).toHaveText(/Dez/);
        await expect(picker.locator('select.ui-datepicker-year')).toHaveValue('2026');
        await picker.locator('td[data-month="11"][data-year="2026"] a[data-date="25"]').click();
        await expect(input).toHaveValue('25/12/2026');
      }

      await fillField(box.locator('#dmy_datetime_time'), '22:30');
      await saveDraft(page);

      await openEditor(page, id);
      await expect(box.locator('#dmy_datetime_date')).toHaveValue('25/12/2026');
      await expect(box.locator('#dmy_text_date')).toHaveValue('25/12/2026');
      await expect.poll(() => readField(page, nonce, id, 'dmy_datetime')).toBe('1798237800');
    } finally {
      await page.context().clearCookies({ name: 'cmb2_e2e_locale' });
      await deletePage(page, nonce, id);
    }
  });

  test('Default, month-name, timestamp and time-zone fields save as before', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id } = await createDraftPage(page, nonce);
    try {
      await openEditor(page, id);
      const box = page.locator(BOX);
      await fillField(box.locator('#us_text_date'), '12/25/2026');
      await fillField(box.locator('#us_date_timestamp'), '12/25/2026');
      await fillField(box.locator('#us_datetime_date'), '12/25/2026');
      await fillField(box.locator('#us_datetime_time'), '10:00 PM');
      await fillField(box.locator('#named_month_date'), 'December 25, 2026');
      await fillField(box.locator('#dmy_date_timestamp'), '25/12/2026');
      await fillField(box.locator('#dmy_datetime_tz_date'), '25/12/2026');
      await fillField(box.locator('#dmy_datetime_tz_time'), '22:30');
      // A named zone at offset 0 in December; the sanitizer stores a plain 'UTC' as 'Europe/London'.
      await box.locator('#dmy_datetime_tz_timezone').selectOption('Europe/London');
      await saveDraft(page);

      await openEditor(page, id);
      await expect(box.locator('#us_text_date')).toHaveValue('12/25/2026');
      await expect(box.locator('#us_date_timestamp')).toHaveValue('12/25/2026');
      await expect(box.locator('#us_datetime_date')).toHaveValue('12/25/2026');
      await expect(box.locator('#us_datetime_time')).toHaveValue('10:00 PM');
      await expect(box.locator('#named_month_date')).toHaveValue('December 25, 2026');
      await expect(box.locator('#dmy_date_timestamp')).toHaveValue('25/12/2026');
      await expect(box.locator('#dmy_datetime_tz_date')).toHaveValue('25/12/2026');
      await expect(box.locator('#dmy_datetime_tz_time')).toHaveValue('22:30');
      await expect(box.locator('#dmy_datetime_tz_timezone')).toHaveValue('Europe/London');

      await expect.poll(() => readField(page, nonce, id, 'us_text_date')).toBe('12/25/2026');
      await expect.poll(() => readField(page, nonce, id, 'us_date_timestamp')).toBe('1798156800');
      await expect.poll(() => readField(page, nonce, id, 'us_datetime')).toBe('1798236000');
      await expect.poll(() => readField(page, nonce, id, 'named_month_date')).toBe('1798156800');
      await expect.poll(() => readField(page, nonce, id, 'dmy_date_timestamp')).toBe('1798156800');
    } finally {
      await deletePage(page, nonce, id);
    }
  });

  test('REST keeps numeric timestamps and saves day-first date/time pairs', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id } = await createDraftPage(page, nonce);
    try {
      let response = await writeField(page, nonce, id, 'dmy_datetime', 1798237800);
      expect(response.status()).toBe(200);
      await expect.poll(() => readField(page, nonce, id, 'dmy_datetime')).toBe('1798237800');

      response = await writeField(page, nonce, id, 'dmy_datetime', { date: '25/12/2026', time: '22:30' });
      expect(response.status()).toBe(200);
      await expect.poll(() => readField(page, nonce, id, 'dmy_datetime')).toBe('1798237800');

      await openEditor(page, id);
      const box = page.locator(BOX);
      await expect(box.locator('#dmy_datetime_date')).toHaveValue('25/12/2026');
      await expect(box.locator('#dmy_datetime_time')).toHaveValue('22:30');
    } finally {
      await deletePage(page, nonce, id);
    }
  });

  test('A legacy US-style value in a day-first date field is read as before', async ({ page }) => {
    const nonce = await restNonce(page);
    const { id, title } = await createDraftPage(page, nonce);
    try {
      const response = await writeField(page, nonce, id, 'dmy_text_date', '12/25/2026');
      expect(response.status()).toBe(200);
      await expect.poll(() => readField(page, nonce, id, 'dmy_text_date')).toBe('12/25/2026');

      await openEditor(page, id);
      await expect(page.locator(BOX).locator('#dmy_text_date')).toHaveValue('25/12/2026');

      const row = await pagesListRow(page, id, title);
      await expect(row.locator('td.column-dmy_text_date')).toHaveText('25/12/2026');
    } finally {
      await deletePage(page, nonce, id);
    }
  });
});
