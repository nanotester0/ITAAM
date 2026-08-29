import { useEffect, useRef } from 'react';
import { useTheme } from '@/app/providers/ThemeProvider';
import { buildSwaggerOptions } from '@/features/docs/swaggerOptions';
import '@/features/docs/swagger-ui-itaam.css';

/**
 * Mounts upstream Swagger UI into a DOM node it owns.
 *
 * Swagger UI ships its own React tree. Rendering it through `swagger-ui-react` would fight
 * React 19's concurrent renderer; a `domNode` mount keeps that tree outside ours. The
 * constructor is dynamically imported so the vault bundle does not pay for the explorer.
 */
export function SwaggerUiMount() {
  const containerRef = useRef<HTMLDivElement>(null);
  const { theme } = useTheme();

  useEffect(() => {
    const node = containerRef.current;

    if (node === null) {
      return undefined;
    }

    let cancelled = false;

    const mount = async (): Promise<void> => {
      const { default: SwaggerUI } = await import('swagger-ui');
      await import('swagger-ui/dist/swagger-ui.css');

      if (cancelled) {
        return;
      }

      node.replaceChildren();
      SwaggerUI(buildSwaggerOptions(node, theme));
    };

    void mount();

    return () => {
      cancelled = true;
      node.replaceChildren();
    };
  }, [theme]);

  return (
    <div ref={containerRef} className="itaam-swagger h-full min-h-0 overflow-auto" dir="ltr" />
  );
}
