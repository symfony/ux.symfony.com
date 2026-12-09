<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 *
 * @return array<string, array{    // Import name as key, description of the imported file as value
 *     path: string,               // Logical, relative or absolute path to the file
 *     type?: 'js'|'css'|'json',   // Type of the file, defaults to 'js'
 *     entrypoint?: bool,          // Whether the file is an entrypoint, for 'js' only
 * }|array{
 *     version: string,            // Version of the remote package
 *     package_specifier?: string, // Remote "package-name/path" specifier, defaults to the import name
 *     type?: 'js'|'css'|'json',
 *     entrypoint?: bool,
 * }>
 */
return [
    'app' => ['path' => './assets/app.js', 'entrypoint' => true],
    'app-react' => ['path' => './assets/react/app-react.js', 'entrypoint' => true],
    'app-vue' => ['path' => './assets/vue/app-vue.js', 'entrypoint' => true],
    'demos/inspector' => ['path' => './assets/demos/inspector-app.js', 'entrypoint' => true],
    'demos/live-memory' => ['path' => './assets/demos/live-memory.js', 'entrypoint' => true],
    '@symfony/ux-toolkit/assets/styles/toolkit.css' => ['path' => './vendor/symfony/ux-toolkit/assets/styles/toolkit.css', 'type' => 'css'],
    '@symfony/ux-toolkit/assets/controllers/tabs_controller.js' => ['path' => './vendor/symfony/ux-toolkit/assets/controllers/tabs_controller.js'],
    '@symfony/ux-toolkit/assets/controllers/popover_controller.js' => ['path' => './vendor/symfony/ux-toolkit/assets/controllers/popover_controller.js'],
    '@symfony/ux-toolkit/assets/controllers/clipboard_controller.js' => ['path' => './vendor/symfony/ux-toolkit/assets/controllers/clipboard_controller.js'],
    '@symfony/stimulus-bundle' => ['path' => '@symfony/stimulus-bundle/loader.js'],
    '@symfony/ux-react' => ['path' => '@symfony/ux-react/loader.js'],
    '@symfony/ux-vue' => ['path' => '@symfony/ux-vue/loader.js'],
    '@symfony/ux-translator' => ['path' => '@symfony/ux-translator/translator_controller.js'],
    '@symfony/ux-router' => ['path' => '@symfony/ux-router/router_controller.js'],
    '@symfony/ux-live-component' => ['path' => './vendor/symfony/ux-live-component/assets/dist/live_controller.js'],
    '@symfony/ux-inspector' => ['path' => './vendor/symfony/ux-inspector/assets/dist/inspector.js'],
    'stimulus-clipboard' => ['version' => '4.0.1'],
    '@hotwired/stimulus' => ['version' => '3.2.2'],
    'tom-select' => ['version' => '2.6.2'],
    'react' => ['version' => '18.3.1'],
    'react-dom' => ['version' => '18.3.1'],
    'vue' => ['version' => '3.4.31', 'package_specifier' => 'vue/dist/vue.esm-bundler.js'],
    'swup' => ['version' => '3.1.1'],
    'delegate-it' => ['version' => '6.1.0'],
    '@swup/debug-plugin' => ['version' => '3.0.0'],
    '@swup/fade-theme' => ['version' => '1.0.5'],
    '@swup/forms-plugin' => ['version' => '2.0.1'],
    '@swup/slide-theme' => ['version' => '1.0.5'],
    '@swup/plugin' => ['version' => '2.0.3'],
    '@hotwired/turbo' => ['version' => '8.0.4'],
    'typed.js' => ['version' => '3.0.0'],
    'snarkdown' => ['version' => '2.0.0'],
    'cropperjs' => ['version' => '1.6.2'],
    'intl-messageformat' => ['version' => '10.5.14'],
    '@vue/runtime-dom' => ['version' => '3.4.31'],
    '@vue/runtime-core' => ['version' => '3.4.31'],
    '@vue/shared' => ['version' => '3.4.31'],
    '@vue/reactivity' => ['version' => '3.4.31'],
    '@vue/compiler-dom' => ['version' => '3.4.31'],
    '@vue/compiler-core' => ['version' => '3.4.31'],
    'tslib' => ['version' => '2.6.3'],
    '@formatjs/icu-messageformat-parser' => ['version' => '2.7.8'],
    '@formatjs/icu-skeleton-parser' => ['version' => '1.8.2'],
    '@formatjs/fast-memoize' => ['version' => '2.2.0'],
    'tom-select/dist/css/tom-select.bootstrap5.css' => ['version' => '2.6.2', 'type' => 'css'],
    'cropperjs/dist/cropper.min.css' => ['version' => '1.6.2', 'type' => 'css'],
    'scheduler' => ['version' => '0.23.2'],
    'path-to-regexp' => ['version' => '6.2.1'],
    '@swup/theme' => ['version' => '2.1.0'],
    '@kurkle/color' => ['version' => '0.3.2'],
    'chart.js' => ['version' => '4.4.3'],
    'leaflet' => ['version' => '1.9.4'],
    'leaflet/dist/leaflet.min.css' => ['version' => '1.9.4', 'type' => 'css'],
    '@symfony/ux-leaflet-map' => ['path' => './vendor/symfony/ux-leaflet-map/assets/dist/map_controller.js'],
    'el-transition' => ['version' => '0.0.7'],
    'tom-select/dist/css/tom-select.default.css' => ['version' => '2.6.2', 'type' => 'css'],
    'tom-select/dist/css/tom-select.bootstrap4.css' => ['version' => '2.6.2', 'type' => 'css'],
    'react-dom/client' => ['version' => '18.3.1'],
    'flowbite' => ['version' => '5.0.0'],
    'flowbite-datepicker' => ['version' => '2.0.0'],
    'flowbite/dist/flowbite.min.css' => ['version' => '5.0.0', 'type' => 'css'],
    'flowbite-4' => ['version' => '4.0.2', 'package_specifier' => 'flowbite/lib/esm/index.js'],
    'flowbite-4/dist/flowbite.css' => ['version' => '4.0.2', 'type' => 'css', 'package_specifier' => 'flowbite/dist/flowbite.css'],
    '@hotwired/hotwire-native-bridge' => ['version' => '1.2.2'],
    'tw-animate-css/dist/tw-animate.css' => ['version' => '1.4.0', 'type' => 'css'],
    'shadcn/dist/tailwind.css' => ['version' => '4.6.0', 'type' => 'css'],
    'bootstrap' => ['version' => '5.3.8'],
    'bootstrap/dist/css/bootstrap.min.css' => ['version' => '5.3.8', 'type' => 'css'],
    '@popperjs/core' => ['version' => '2.11.8'],
    '@floating-ui/dom' => ['version' => '1.8.0'],
    '@floating-ui/core' => ['version' => '1.8.0'],
    '@floating-ui/utils' => ['version' => '0.2.12'],
    '@floating-ui/utils/dom' => ['version' => '0.2.12'],
    '@orchidjs/sifter' => ['version' => '1.1.0'],
    '@orchidjs/unicode-variants' => ['version' => '1.1.2'],
    'iconify-icon' => ['version' => '3.0.2'],
    'embla-carousel' => ['version' => '8.6.0'],
    'embla-carousel-autoplay' => ['version' => '8.6.0'],
    '@docsearch/js' => ['version' => '5.1.1'],
    '@docsearch/css/dist/style.min.css' => ['version' => '5.1.1', 'type' => 'css'],
    'sortablejs' => ['version' => '1.15.7'],
    '@symfony/ux-upload' => ['path' => '@symfony/ux-upload/upload_controller.js'],
];
