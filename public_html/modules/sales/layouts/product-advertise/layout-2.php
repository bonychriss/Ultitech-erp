<?php
declare(strict_types=1);

/**
 * Product Advertise Layout 2
 * Serves VirtualFit spatial try-on from /virtualfit_-spatial-try-on.
 */

// layout-2.php lives in modules/sales/layouts/product-advertise ? 4 levels up = public_html
$vfRoot = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'virtualfit_-spatial-try-on';
$vfIndex = $vfRoot . DIRECTORY_SEPARATOR . 'index.html';

if (!is_file($vfIndex)) {
    http_response_code(500);
    echo 'Product advertise layout 2 is missing (' . htmlspecialchars($vfIndex, ENT_QUOTES, 'UTF-8') . ').';
    exit;
}

$html = (string) file_get_contents($vfIndex);

// From modules/sales/*.php URL -> /virtualfit_-spatial-try-on
$vfWebBase = '../../../virtualfit_-spatial-try-on';
$assetBase = $vfWebBase . '/src/assets/';

$html = str_replace(
    [
        'url("/src/assets/images/ppe_models_transparent.png")',
        "url('/src/assets/images/ppe_models_transparent.png')",
        'url("/src/assets/images/ppe_garments_transparent.png")',
        "url('/src/assets/images/ppe_garments_transparent.png')",
    ],
    [
        'url("' . $assetBase . 'images/ppe_models_transparent.png")',
        'url("' . $assetBase . 'images/ppe_models_transparent.png")',
        'url("' . $assetBase . 'images/ppe_garments_transparent.png")',
        'url("' . $assetBase . 'images/ppe_garments_transparent.png")',
    ],
    $html
);
$html = str_replace('"/src/assets/', '"' . $assetBase, $html);
$html = str_replace("'/src/assets/", "'" . $assetBase, $html);

$companyName = trim((string) (($layout2Brand['name'] ?? '') ?: ''));
if ($companyName !== '') {
    $safeTitle = htmlspecialchars($companyName . ' ù PPE Spatial Try-On', ENT_QUOTES, 'UTF-8');
    $html = (string) preg_replace(
        '#<title>[^<]*</title>#i',
        '<title>' . $safeTitle . '</title>',
        $html,
        1
    );
}

// Advertise quote config for VirtualFit Get quote sheet
$productsPayload = [];
if (!empty($layout2Products) && is_array($layout2Products)) {
    foreach ($layout2Products as $product) {
        if (!is_array($product)) {
            continue;
        }
        $productsPayload[] = [
            'id' => (int) ($product['id'] ?? 0),
            'name' => (string) ($product['name'] ?? ''),
            'code' => (string) ($product['product_code'] ?? ''),
            'image' => (string) ($product['image_url'] ?? ''),
            'category' => (string) ($product['category_name'] ?? ''),
        ];
    }
}

$formAction = (string) ($_SERVER['REQUEST_URI'] ?? 'document_advertise.php');
$formAction = strtok($formAction, '?') ?: 'document_advertise.php';
$query = [
    'doc' => $docType ?? 'invoice',
    'id' => $docId ?? 0,
    't' => $token ?? '',
    'module' => 'sales',
    'layout' => 2,
];
if (!empty($_GET['company_slug'])) {
    $query['company_slug'] = (string) $_GET['company_slug'];
}
$formAction .= '?' . http_build_query($query);

$dnUrl = (string) ($deliveryNoteUrl ?? '');
$adConfig = [
    'nonce' => (string) ($formNonce ?? ''),
    'form_action' => $formAction,
    'wa_digits' => (string) ($waPhoneDigits ?? ''),
    'doc_kind' => (($docType ?? '') === 'invoice') ? 'invoice' : 'quotation',
    'doc_label' => (string) (($layout2Meta['doc_number'] ?? '') ?: ''),
    'customer' => (string) ($customerName ?? ''),
    'whatsapp_url' => (string) ($inquiryWhatsapp ?? ''),
    'delivery_note_url' => $dnUrl,
    'delivery_note_json' => $dnUrl !== ''
        ? ($dnUrl . (str_contains($dnUrl, '?') ? '&' : '?') . 'format=json')
        : '',
    'inquiry_ok' => !empty($inquiryOk),
    'inquiry_error' => (string) ($inquiryError ?? ''),
    'inquiry_product' => is_array($inquiryProduct ?? null) ? [
        'id' => (int) ($inquiryProduct['id'] ?? 0),
        'name' => (string) ($inquiryProduct['name'] ?? ''),
        'code' => (string) ($inquiryProduct['code'] ?? ''),
        'image' => (string) ($inquiryProduct['image'] ?? ''),
    ] : null,
    'products' => $productsPayload,
];

$bootScript = '<script>window.__VF_AD__=' . json_encode($adConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>';
if (stripos($html, '</head>') !== false) {
    $html = (string) preg_replace('#</head>#i', $bootScript . '</head>', $html, 1);
} else {
    $html = $bootScript . $html;
}

header('Content-Type: text/html; charset=utf-8');
echo $html;
