export interface CommandSpec {
  binary: string;
  args: string[];
}

export const DEFAULT_COMMAND = 'php artisan modulate:check --json';

/**
 * Splits a configured shell-like command string into an executable binary and argument vector.
 * Supports single and double quotes for paths containing spaces and ensures --json (and optional --use-ast).
 */
export function parseCommandSpec(rawCommand: string | undefined, useAst = false): CommandSpec {
  const trimmed = (rawCommand ?? '').trim();
  const tokens = tokenizeCommand(trimmed.length > 0 ? trimmed : DEFAULT_COMMAND);

  if (tokens.length === 0) {
    tokens.push('php', 'artisan', 'modulate:check', '--json');
  }

  const [binary, ...args] = tokens;

  if (!args.includes('--json') && !args.some((arg) => arg.startsWith('--format='))) {
    args.push('--json');
  }

  if (useAst && !args.includes('--use-ast')) {
    args.push('--use-ast');
  }

  return { binary, args };
}

function tokenizeCommand(input: string): string[] {
  const tokens: string[] = [];
  let current = '';
  let quote: '"' | "'" | null = null;

  for (let i = 0; i < input.length; i++) {
    const ch = input[i];

    if (quote !== null) {
      if (ch === quote) {
        quote = null;
      } else {
        current += ch;
      }
      continue;
    }

    if (ch === '"' || ch === "'") {
      quote = ch;
      continue;
    }

    if (/\s/.test(ch)) {
      if (current.length > 0) {
        tokens.push(current);
        current = '';
      }
      continue;
    }

    current += ch;
  }

  if (current.length > 0) {
    tokens.push(current);
  }

  return tokens;
}
