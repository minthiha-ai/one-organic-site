// The photos to show for one size of a product, in display order:
//   1. the size's own main picture (the studio shot uploaded in the admin),
//   2. photos that belong to this size alone (the soaps' Shopee photos),
//   3. photos shared by every size (the oil's and syrup's Shopee photos).
// `framed` marks the main picture: a transparent-background product shot that
// is drawn smaller, with margin, rather than edge to edge like a photograph.
// A photo that appears twice is listed once. Both gallery lists are absent
// from a catalog response cached before the gallery existed.
export function productPhotos(product, variant) {
  const photos = [];
  const seen = new Set();
  const add = (url, thumb, framed = false) => {
    if (!url || seen.has(url)) return;
    seen.add(url);
    photos.push({ url, thumb: thumb || url, framed });
  };

  add(variant.image_url, variant.thumb_url, true);
  for (const photo of variant.gallery ?? []) add(photo.url, photo.thumb_url);
  for (const photo of product.gallery ?? []) add(photo.url, photo.thumb_url);

  return photos;
}
