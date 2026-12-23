<?php

class AttioService
{
    private $baseUrl = "https://api.attio.com/v2/objects";

    // Create the record, or update it if the matching value already exists
    private function assert($object, $matchingAttribute, $values)
    {
        $apiKey = getenv('ATTIO_API_KEY');
        if (!$apiKey) {
            error_log("Attio: ATTIO_API_KEY not set");
            return null;
        }

        $ch = curl_init("{$this->baseUrl}/{$object}/records?matching_attribute={$matchingAttribute}");
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer {$apiKey}",
                "Content-Type: application/json"
            ],
            CURLOPT_POSTFIELDS => json_encode(["data" => ["values" => $values]])
        ]);

        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($code < 200 || $code >= 300) {
            error_log("Attio {$object} error ({$code}): {$response} {$error}");
            return null;
        }

        $result = json_decode($response, true);
        return $result['data']['id']['record_id'] ?? null;
    }

    public function syncContact($name, $email)
    {
        if (empty($email)) {
            return null;
        }

        $parts = explode(" ", trim($name), 2);

        return $this->assert("people", "email_addresses", [
            "name" => [[
                "first_name" => $parts[0],
                "last_name" => $parts[1] ?? "",
                "full_name" => trim($name)
            ]],
            "email_addresses" => [$email]
        ]);
    }

    // Reads the invoice from the database and creates/updates its Deal
    public function syncInvoice($conn, $invoiceId, $paymentStatus = null)
    {
        $invoiceId = (int) $invoiceId;

        $result = mysqli_query($conn, "
            SELECT invoices.invoice_no, invoices.grand_total, invoices.payment_status,
                   contacts.name, contacts.email
            FROM invoices
            JOIN contacts ON contacts.id = invoices.contact_id
            WHERE invoices.id = '$invoiceId'
        ");
        $invoice = $result ? mysqli_fetch_assoc($result) : null;
        if (!$invoice) {
            return null;
        }

        $status = $paymentStatus ?: $invoice['payment_status'];
        $personId = $this->syncContact($invoice['name'], $invoice['email']);

        $values = [
            "ims_invoice_id" => (string) $invoiceId,
            "name" => "Invoice " . $invoice['invoice_no'],
            "stage" => $status === 'Paid' ? "Won 🎉" : "In Progress",
            "owner" => getenv('ATTIO_OWNER_EMAIL'),
            "value" => (float) $invoice['grand_total'],
            "payment_status" => $status
        ];

        if ($personId) {
            $values["associated_people"] = [[
                "target_object" => "people",
                "target_record_id" => $personId
            ]];
        }

        return $this->assert("deals", "ims_invoice_id", $values);
    }
}
