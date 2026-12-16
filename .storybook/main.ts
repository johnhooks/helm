import type { StorybookConfig } from "@storybook/react-vite";
import { join } from "path";
import { fileURLToPath } from "url";

const __dirname = fileURLToPath(new URL(".", import.meta.url));

const config: StorybookConfig = {
  stories: [
    "../resources/packages/bridge/src/components/ship-systems-card.stories.tsx",
    "../resources/packages/bridge/src/stories/**/*.stories.@(js|jsx|mjs|ts|tsx)",
    "../resources/packages/ui/src/**/*.mdx",
    "../resources/packages/ui/src/**/*.stories.@(js|jsx|mjs|ts|tsx)",
    "../resources/packages/shell/src/**/*.stories.@(js|jsx|mjs|ts|tsx)",
    "../resources/packages/ship-view/src/**/*.stories.@(js|jsx|mjs|ts|tsx)",
    "../resources/packages/astrometric/src/**/*.stories.@(js|jsx|mjs|ts|tsx)",
    "../resources/packages/stellar/src/**/*.stories.@(js|jsx|mjs|ts|tsx)",
  ],
  framework: {
    name: "@storybook/react-vite",
    options: {},
  },
  docs: {},
  typescript: {
    reactDocgen: "react-docgen-typescript",
  },
  async viteFinal(config) {
    const { mergeConfig } = await import("vite");
    return mergeConfig(config, {
      resolve: {
        alias: {
          "@helm/ui": join(__dirname, "../resources/packages/ui/src"),
          "@helm/actions": join(__dirname, "../resources/packages/actions/src"),
          "@helm/nav": join(__dirname, "../resources/packages/nav/src"),
          "@helm/ships": join(__dirname, "../resources/packages/ships/src"),
          "@helm/shell": join(__dirname, "../resources/packages/shell/src"),
          "@helm/ship-view": join(__dirname, "../resources/packages/ship-view/src"),
          "@helm/astrometric": join(__dirname, "../resources/packages/astrometric/src"),
          "@helm/errors": join(__dirname, "../resources/packages/errors/src"),
          "@helm/stellar": join(__dirname, "../resources/packages/stellar/src"),
          "@helm/types": join(__dirname, "../resources/packages/types/src"),
        },
        dedupe: ["react", "react-dom"],
      },
      optimizeDeps: {
        include: ["@wordpress/components"],
      },
    });
  },
};

export default config;
