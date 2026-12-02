import { copyFile, cp, mkdir } from 'node:fs/promises';

const assets = ['style.css', 'app.js', 'img/rs-puri-cinere20220211.webp', 'vendor/tabler/tabler.min.css', 'vendor/tabler/LICENSE'];
await mkdir('dist/vendor/tabler', { recursive: true });
await mkdir('dist/img', { recursive: true });
for (const asset of assets) {
    await copyFile('public/' + asset, 'dist/' + asset);
}
await cp('public/assets', 'dist/assets', { recursive: true });
