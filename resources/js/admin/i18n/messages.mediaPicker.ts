/**
 * MediaPickerModal strings (Figma 294:2661 / 303:55922) and the product images panel's
 * "Choose from library" entry, spread into `en` / `bn` in messages.ts. The library
 * screen's own strings (tiles, alt chips, queue rows) live in messages.media.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western.
 */
export const mediaPickerEn = {
    'picker.dialog': 'Choose media',
    'picker.close': 'Close',
    'picker.tabs': 'Media source',
    'picker.tab.library': 'Library',
    'picker.tab.upload': 'Upload',

    'picker.product.title': 'Choose product images',
    'picker.product.replaceTitle': 'Replace image {n}',
    'picker.product.replaceVideo': 'Replace the video',
    'picker.product.subtitle': '{product} · gallery has {count} of {max} images',
    'picker.product.hint': 'Product images: square 1:1, at least 1200 × 1200. JPG, PNG, WebP or AVIF, up to 10 MB. Both English and বাংলা alt text are needed before the product can be published.',
    'picker.product.uploadHint': 'JPG, PNG, WebP or AVIF · max 10 MB each · square 1:1, min 1200 × 1200 · video: MP4 or WebM, max 50 MB · uploads go to {folder}',
    'picker.product.open': 'Choose from library',
    'picker.product.attachFailed': '{name} was not added: {reason}',
    'picker.product.attached': '{count} image(s) added to the gallery',

    'picker.folders': 'Folders',
    'picker.search': 'Search media',
    'picker.searchIn': 'Search {count} files in {folder}',
    'picker.grid': 'Library files',
    'picker.showing': 'Showing {shown} of {total}',
    'picker.empty': 'No files here yet. Upload some on the Upload tab.',
    'picker.noResults': 'No files match “{search}”.',
    'picker.clearSearch': 'Clear search',

    'picker.flag.crop': 'Not 1:1 — will crop',
    'picker.flag.small': 'Below {min} px',
    'picker.flag.processing': 'Still processing',
    'picker.pick': '{name}, {meta}',
    'picker.pickOrdered': '{name}, {meta}, pick {n}',

    'picker.altWarningOne': '1 selected image has no বাংলা alt text. You can insert it now, but the product stays unpublished until it is added.',
    'picker.altWarningMany': '{count} selected images have no বাংলা alt text. You can insert them now, but the product stays unpublished until they are added.',
    'picker.uploadAltWarning': '{count} new image(s) need alt text in English and বাংলা before the product can be published.',
    'picker.addAlt': 'Add alt text',

    'picker.footer.ordered': '{count} selected · numbers set the gallery order, 1 is the primary image',
    'picker.footer.single': '{count} selected',
    'picker.footer.full': '{count} selected · the gallery has room for {max} more',
    'picker.footer.upload': '{ready} ready to insert · {failed} failed are not inserted',
    'picker.footer.uploadNoFailed': '{ready} ready to insert',
    'picker.maxReached': 'The gallery has room for {max} more. Deselect an image to pick another.',
    'picker.insert': 'Insert',
    'picker.insertOne': 'Insert 1 image',
    'picker.insertMany': 'Insert {count} images',
    'picker.inserting': 'Inserting…',

    'picker.drop': 'Drop images here or browse',
    'picker.dropActive': 'Drop to upload',
    'picker.browse': 'Browse files',
    'picker.uploadQueue': 'Uploads',
};
