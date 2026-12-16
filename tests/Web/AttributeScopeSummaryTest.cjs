const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/admin/attributes.js'), 'utf8');
const attributeScopeSummary = vm.runInNewContext(`${script}\nattributeScopeSummary`, {});

// The English texts AttributeScopeSummary::texts() gives the page, for the reservation category.
const texts = {
  askedWhen: 'Collected when %s.',
  askedAlways: 'Always collected.',
  and: 'and',
  or: 'or',
  orWhen: 'or when',
  visibleTo: 'Visible to %s',
  changeableBy: 'changeable by %s',
  categories: {
    1: {
      rules: {
        user: 'the person booking is',
        group: 'the person booking is in group',
        resource: 'the resource is',
        resource_type: 'the resource type is',
        schedule: 'the schedule is',
      },
      levels: { everyone: 'everyone', owner: 'the person booking', admin: 'administrators only' },
    },
  },
};

test('the dialog builds the same sentence as the list (AttributeScopeSummaryTest::testSummaryForTwoCases)', () => {
  // Rules are read in the category's order, not the order they were added in.
  const cases = [{ schedule: ['Main'], resource: ['Room A'] }, { group: ['External'] }];

  assert.equal(
    attributeScopeSummary(texts, 1, cases, 'owner', 'admin'),
    'Collected when the resource is Room A and the schedule is Main, or when the person booking is in group External.' +
      ' Visible to the person booking, changeable by administrators only.'
  );
});

test('no case is always collected, and names keep a dollar sign as typed', () => {
  assert.equal(
    attributeScopeSummary(texts, 1, [], 'everyone', 'owner'),
    'Always collected. Visible to everyone, changeable by the person booking.'
  );
  assert.equal(
    attributeScopeSummary(texts, 1, [{ resource: ["Room $&'", 'B'] }], 'everyone', 'owner'),
    "Collected when the resource is Room $&' or B. Visible to everyone, changeable by the person booking."
  );
  // every %s is filled in, as str_replace does
  assert.equal(
    attributeScopeSummary({ ...texts, visibleTo: '%s see it (%s)' }, 1, [], 'admin', 'admin'),
    'Always collected. administrators only see it (administrators only), changeable by administrators only.'
  );
});
