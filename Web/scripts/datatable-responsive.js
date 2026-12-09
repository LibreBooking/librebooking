/**
 * Helpers for DataTables with Responsive enabled (the `responsive=true`
 * option of the datatable Smarty plugin).
 */

/**
 * Returns the table row that holds an element's record. Responsive moves the
 * hidden cells into a child row (`tr.child`) right after the record's row, so
 * for an element there the record's row is the child row's previous sibling.
 *
 * @param {Element} element An element inside a table row.
 * @returns {?HTMLTableRowElement} The record's row, or null when the element is not in a row.
 */
// eslint-disable-next-line no-unused-vars -- Used by the admin page scripts.
function dataTableRowOf(element) {
  const row = element.closest('tr');
  if (row?.classList.contains('child')) {
    return row.previousElementSibling;
  }
  return row;
}

/**
 * Lays out a Responsive child row list with Bootstrap classes: the list spans
 * the row, and each hidden column is a label and value pair that stacks on
 * narrow screens. An item with the class `dtr-no-title`, set from the column
 * header, shows only its value, across the row.
 *
 * @param {HTMLUListElement} list The `ul.dtr-details` list of a child row.
 */
function layOutResponsiveDetails(list) {
  list.classList.add('d-flex', 'flex-column', 'gap-1', 'w-100');
  for (const item of list.children) {
    item.classList.add('d-flex', 'flex-wrap');
    const title = item.querySelector(':scope > .dtr-title');
    const data = item.querySelector(':scope > .dtr-data');
    if (item.classList.contains('dtr-no-title')) {
      title?.classList.add('d-none');
      data?.classList.add('col-12');
    } else {
      title?.classList.add('col-12', 'col-sm-4', 'col-lg-3', 'col-xl-2', 'fw-bold');
      data?.classList.add('col-12', 'col-sm');
    }
  }
}

// Responsive fires `responsive-display` each time it shows or redraws a child
// row. This file loads after the page's tables are created, so it can listen on them.
DataTable.tables({ api: true }).on('responsive-display', function (e, api) {
  api.table().node().querySelectorAll('tr.child ul.dtr-details').forEach(layOutResponsiveDetails);
});
