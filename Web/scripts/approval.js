function Approval(opts) {
  var options = opts;

  var elements = {
    approveButton: $('#btnApprove'),
    referenceNumber: $('#referenceNumber'),
  };

  function initReservation() {
    elements.approveButton.click(function () {
      $('<span class="spinner-border spinner-border-sm"/>').insertAfter(elements.approveButton);
      elements.approveButton.hide();
      approve(elements.referenceNumber.val());
    });
  }

  function approve(referenceNumber) {
    // The page reads rn and rs from the query string; the POST body carries the CSRF token.
    $.ajax({
      url: options.url + '?' + $.param({ rn: referenceNumber, rs: options.responseType }),
      type: 'POST',
      dataType: 'json',
      data: { CSRF_TOKEN: $('#csrf_token').val() },
      success: function (data) {
        if (options.returnUrl) {
          window.location = options.returnUrl.replace(/&amp;/g, '&');
        } else {
          window.location.reload();
        }
      },
    });
  }

  return {
    initReservation: initReservation,
    Approve: approve,
  };
}
