{{-- Bank account the donor should transfer to — $bank is the event's own override when it has one (see DonationReceiptService::sendPendingNotice()). --}}
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e2ddd3; border-collapse: collapse; margin: 0 0 22px 0;">
            <tr>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #7b6b5a; font-size: 13px; width: 40%;">Account Name</td>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #17110a; font-size: 14px; font-weight: 700;">{{ $bank['account_name'] }}</td>
            </tr>
            <tr>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #7b6b5a; font-size: 13px;">Bank Name</td>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #2d2520; font-size: 14px;">{{ $bank['bank_name'] }}</td>
            </tr>
            <tr>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #7b6b5a; font-size: 13px;">BSB</td>
              <td style="padding: 12px 16px; border-bottom: 1px solid #e2ddd3; color: #2d2520; font-size: 14px;">{{ $bank['bsb'] }}</td>
            </tr>
            <tr>
              <td style="padding: 12px 16px; color: #7b6b5a; font-size: 13px;">Account Number</td>
              <td style="padding: 12px 16px; color: #2d2520; font-size: 14px;">{{ $bank['account_number'] }}</td>
            </tr>
          </table>
