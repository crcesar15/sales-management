import { defineConfig, normalizePath } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import Inspector from "vite-plugin-vue-inspector";
import path from "path";
import fs from "fs";
import os from "os";
import tailwindcss from "@tailwindcss/vite";

const tlsKey = path.join(os.homedir(), ".config/sales-management/sales.local.key");
const tlsCert = "/etc/ssl/certs/sales.local.crt";
const useLocalTls = fs.existsSync(tlsKey) && fs.existsSync(tlsCert);

export default defineConfig({
  server: {
      host: '0.0.0.0',
      ...(useLocalTls ? {
          https: { key: fs.readFileSync(tlsKey), cert: fs.readFileSync(tlsCert) },
          cors: { origin: ['https://sales.local', 'https://192.168.1.68'] },
      } : {}),
      hmr: {
          host: useLocalTls ? '192.168.1.68' : '192.168.31.95'
      }
  },
  plugins: [
    {
      // Share tokens with existing Vue @apply styles without emitting global CSS in each component.
      name: "sales:tailwind-vue-reference",
      enforce: "pre",
      transform(code, id) {
        if (id.includes(".vue?vue&type=style&") && code.includes("@apply")) {
          const stylesheet = normalizePath(path.resolve(__dirname, "resources/css/app.css"));
          return `@reference ${JSON.stringify(stylesheet)};${code}`;
        }
      },
    },
    tailwindcss(),
    // The plugin applies only to serve. Gentle Browser owns selection, not the editor overlay.
    Inspector({
      appendTo: /resources\/js\/(app\.ts|login\/index\.js)$/,
      toggleButtonVisibility: "never",
      toggleComboKey: false,
      viteDevtools: false,
      launchEditor: "",
    }),
    laravel({
      input: [
        "resources/js/app.ts",
        "resources/js/login/index.js",
        "resources/sass/app.scss",
        "resources/css/app.css",
      ],
      refresh: true,
    }),
    vue({
      template: {
        transformAssetUrls: {
          base: null,
          includeAbsolute: false,
        },
      },
    }),
  ],
  resolve: {
    alias: {
      "vue": "vue/dist/vue.esm-bundler.js",
      "@": path.resolve(__dirname, "resources/js"),
      "@pages": path.resolve(__dirname, "resources/js/Pages"),
      "@composables": path.resolve(__dirname, "resources/js/Composables"),
      "@app-types": path.resolve(__dirname, "resources/js/Types"),
      "@layouts": path.resolve(__dirname, "resources/js/Layouts"),
      "@directives": path.resolve(__dirname, "resources/js/Directives"),
      "@stores": path.resolve(__dirname, "resources/js/Stores"),
      "@plugins": path.resolve(__dirname, "resources/js/Plugins"),
    },
  },
});
