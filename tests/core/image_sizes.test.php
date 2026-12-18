<?php
/**
 * Image sizes: the registry (ImageSizes), the scaler bounds (each number an upper limit, proportions kept, never
 * enlarged unless allowed), the storage answering only enabled sizes (301 otherwise), the upload clamp.
 */
include_once("utils/ImageSizes.php");
include_once("utils/ImageScaler.php");
include_once("storage/DataBuffer.php");
include_once("storage/ImageStorageObject.php");
include_once("input/DataInputFactory.php");
include_once("input/validators/ImageUploadValidator.php");
include_once(__DIR__ . "/../harness/http.php");

Spark::Set(Config::IMAGE_SCALER_OUTPUT_FORMAT, "image/png");
Spark::Set(Config::IMAGE_SCALER_OUTPUT_QUALITY, 80);
Spark::Set(Config::IMAGE_SCALER_UPSCALE, false);
Spark::Set(Config::IMAGE_SCALER_WATERMARK_ENABLED, false);
Spark::Set(Config::IMAGE_SCALER_WATERMARK_POSITION, 4);

function pngOf(int $width, int $height) : string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 40, 120, 200));
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

function scaledSize(int $boundWidth, int $boundHeight, int $width, int $height, bool $upscale = false) : string
{
    $buffer = new DataBuffer();
    $buffer->setData(pngOf($width, $height));
    $scaler = new ImageScaler($boundWidth, $boundHeight);
    $scaler->setUpscaleEnabled($upscale);
    $scaler->process($buffer);
    $image = imagecreatefromstring($buffer->data());
    return imagesx($image) . "x" . imagesy($image);
}

test("registry: the core sizes, the next larger enabled size, a disabled size stays disabled", function () {
    ImageSizes::Enable(...ImageSize::cases());
    assertSame(array(64, 128, 256), array_values(array_intersect(ImageSizes::Enabled(), array(64, 128, 256))));
    assertSame(128, ImageSizes::Allowed(128), "an enabled size");
    assertSame(128, ImageSizes::Allowed(100), "the next larger");
    assertSame(0, ImageSizes::Allowed(0), "no limit");
    $largest = max(ImageSizes::Enabled());
    assertSame($largest, ImageSizes::Allowed($largest + 1000), "above them all: the largest");
    assertSame(64, ImageSizes::Pixels(ImageSize::Tiny));
    assertSame(0, ImageSizes::Pixels(-1));

    ImageSizes::Enable(1200);
    assertTrue(ImageSizes::IsEnabled(1200), "a size of the site");
    ImageSizes::Disable(1200);
    ImageSizes::Enable(1200);
    assertTrue(!ImageSizes::IsEnabled(1200), "a disabled size is not enabled again by a later layer");
});

test("scaler: each number an upper limit, proportions kept, nothing cut, never enlarged", function () {
    if (!function_exists("imagecreatetruecolor")) skip("gd not available");
    assertSame("256x384", scaledSize(256, 0, 600, 900), "width bound - a portrait");
    assertSame("171x256", scaledSize(0, 256, 600, 900), "height bound - a portrait");
    assertSame("171x256", scaledSize(256, 256, 600, 900), "box - a portrait fits by its height");
    assertSame("256x171", scaledSize(256, 256, 900, 600), "box - a landscape fits by its width");
    assertSame("100x50", scaledSize(256, 0, 100, 50), "smaller than the bound: as it is");
    assertSame("256x128", scaledSize(256, 0, 100, 50, true), "enlarged only when allowed");
    assertSame("600x900", scaledSize(0, 0, 600, 900), "no bounds: the original");
});

test("storage: an enabled size is answered, another one 301 to the allowed address", function () {
    if (!function_exists("imagecreatetruecolor")) skip("gd not available");
    $pdo = TestPDO();
    $object = new ImageStorageObject();
    $object->setFilename("blue.png");
    $object->setData(pngOf(600, 900));
    $pdo->prepare("INSERT INTO pics (photo) VALUES (?)")->execute(array(serialize($object)));
    $id = (int)$pdo->lastInsertId();
    try {
        //query style
        [$status, , $body] = httpRequest("storage.php", "cmd=image&class=PicsBean&id=$id&width=128&height=0");
        assertSame(200, $status, "enabled width");
        $image = imagecreatefromstring($body);
        assertSame("128x192", imagesx($image) . "x" . imagesy($image), "scaled by the width, proportions kept");

        [$status, $headers] = httpRequest("storage.php", "cmd=image&class=PicsBean&id=$id&width=100&height=0");
        assertSame(301, $status, "not enabled");
        assertTrue(str_contains($headers["location"] ?? "", "width=128"), "to the next larger: " . ($headers["location"] ?? ""));

        [$status, $headers] = httpRequest("storage.php", "cmd=image&class=PicsBean&id=$id&width=128&height=64");
        assertSame(301, $status, "a box that is not square");
        assertTrue(str_contains($headers["location"] ?? "", "width=128") && str_contains($headers["location"] ?? "", "height=0"), "to the width: " . ($headers["location"] ?? ""));

        //slug style: the size segments of the path
        $route = "image/PicsBean/$id/300/0/blue.$id.webp";
        [$status, $headers] = httpRequest("storage.php", "route=" . $route, array(), "/assets/$route");
        assertSame(301, $status, "slug: not enabled");
        $largest = max(ImageSizes::Enabled());
        assertSame("/assets/image/PicsBean/$id/" . ImageSizes::Allowed(300) . "/0/blue.$id.webp", $headers["location"] ?? "", "slug: the size segment");
        assertTrue(ImageSizes::Allowed(300) === $largest || ImageSizes::Allowed(300) >= 300, "the next larger or the largest");
    }
    finally {
        $pdo->exec("DELETE FROM pics WHERE pid = $id");
    }
});

test("upload clamp: the original fits inside the box, not enlarged by default", function () {
    if (!function_exists("imagecreatetruecolor")) skip("gd not available");
    Spark::Set(Config::IMAGE_UPLOAD_DOWNSCALE, true);
    Spark::Set(Config::IMAGE_UPLOAD_UPSCALE, false);
    Spark::Set(Config::IMAGE_UPLOAD_STORE_QUALITY, 80);
    Spark::Set(Config::IMAGE_UPLOAD_DEFAULT_WIDTH, 1280);
    Spark::Set(Config::IMAGE_UPLOAD_DEFAULT_HEIGHT, 720);
    $validator = new ImageUploadValidator();
    $validator->setResizedSize(1280, 720);

    $clamp = function (int $width, int $height) use ($validator) : string {
        $object = new ImageStorageObject();
        $object->setData(pngOf($width, $height));
        $validator->processObject($object);
        $image = imagecreatefromstring($object->data());
        return imagesx($image) . "x" . imagesy($image) . " " . $object->getWidth() . "x" . $object->getHeight();
    };
    assertSame("1280x320 1280x320", $clamp(2000, 500), "a wide one fits by its width (it was scaled to the height and grew)");
    assertSame("480x720 480x720", $clamp(1000, 1500), "a tall one fits by its height");
    assertSame("640x360 640x360", $clamp(640, 360), "smaller: as it is");
});

test("srcset candidates: the asked size, the larger enabled ones up to 2x, the next one above", function () {
    ImageSizes::Enable(...ImageSize::cases());
    ImageSizes::Enable(275, 640, 1280);
    assertSame(array(275, 512, 640), ImageSizes::Candidates(275), "275: the ones up to 550 and the next above");
    assertSame(array(640, 1280), ImageSizes::Candidates(640));
    assertSame(array(64, 128), ImageSizes::Candidates(64), "the 2x itself");
    assertSame(array(256, 275, 512), ImageSizes::Candidates(256), "every size up to 2x - 512 is the 2x");
    assertSame(array(256, 275, 512), ImageSizes::Candidates(200), "an asked size not enabled: from the one answered (256)");
    assertSame(array(), ImageSizes::Candidates(0), "no limit - nothing to choose");
    assertSame(array(), ImageSizes::Candidates(max(ImageSizes::Enabled())), "the largest - nothing above");
    assertSame(array(128, 256), ImageSizes::Candidates(128, 1.5), "a smaller factor: the next one above 192");
});

test("Image: src, srcset of the candidates and sizes in rem (the asked width); a square box stays square; a height - densities", function () {
    include_once("components/Image.php");
    include_once("storage/StorageItem.php");
    Spark::Set(Config::STORAGE_ITEM_SLUG, false);
    ImageSizes::Enable(...ImageSize::cases());
    ImageSizes::Enable(275, 640, 1280);
    $html = function (Image $image) : string {
        ob_start();
        $image->render();
        return html_entity_decode(ob_get_clean());
    };
    $image = new Image();
    $image->setStorageItem(new StorageItem(7, "PicsBean"));
    $image->setPhotoSize(275, 275);
    $image->setAttribute("loading", "lazy");
    $out = $html($image);
    assertTrue(preg_match("/srcset=['\"]([^'\"]+)['\"]/", $out, $m) === 1, "a srcset: $out");
    $parts = array_map("trim", explode(",", $m[1]));
    assertSame(3, count($parts));
    assertTrue(str_ends_with($parts[0], " 275w") && str_contains($parts[0], "width=275") && str_contains($parts[0], "height=275"), $parts[0]);
    assertTrue(str_ends_with($parts[1], " 512w") && str_contains($parts[1], "width=512") && str_contains($parts[1], "height=512"), $parts[1]);
    assertTrue(str_ends_with($parts[2], " 640w") && str_contains($parts[2], "width=640") && str_contains($parts[2], "height=640"), $parts[2]);
    assertTrue(preg_match("/sizes=['\"]17\.1875rem['\"]/", $out) === 1, "sizes: $out");

    $image = new Image();
    $image->setStorageItem(new StorageItem(7, "PicsBean"));
    $image->setPhotoSize(640);
    $image->setSizes("100vw");
    $out = $html($image);
    assertTrue(str_contains($out, "width=1280&height=0 1280w") && preg_match("/sizes=['\"]100vw['\"]/", $out) === 1, "a width: $out");

    $image->setSrcset(false);
    $out = $html($image);
    assertTrue(!str_contains($out, "srcset") && !str_contains($out, "sizes="), "off: $out");

    $image = new Image();
    $image->setStorageItem(new StorageItem(7, "PicsBean"));
    $image->setPhotoSize(0, 640);
    $out = $html($image);
    assertTrue(str_contains($out, "width=0&height=640 1x") && str_contains($out, "width=0&height=1280 2x") && !str_contains($out, "sizes="), "a height alone: densities: $out");
});
