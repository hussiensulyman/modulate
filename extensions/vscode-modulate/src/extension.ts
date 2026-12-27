import { execFile } from 'node:child_process';
import * as fs from 'node:fs';
import * as path from 'node:path';
import { promisify } from 'node:util';
import * as vscode from 'vscode';
import { DEFAULT_COMMAND, parseCommandSpec } from './command';
import {
  formatViolationMessage,
  parseCheckOutput,
  resolveViolationFilePath,
  shouldIgnoreSavedPath,
  Violation,
} from './diagnostics';

const execFileAsync = promisify(execFile);
const modulateCommand = 'modulate.runCheck';
const diagnosticSource = 'modulate';

interface ExecError extends Error {
  stdout?: string;
  stderr?: string;
}

export function activate(context: vscode.ExtensionContext): void {
  const diagnostics = vscode.languages.createDiagnosticCollection(diagnosticSource);
  const output = vscode.window.createOutputChannel('Modulate');
  context.subscriptions.push(diagnostics, output);

  let runInProgress = false;
  let rerunRequested = false;
  let debounceTimer: ReturnType<typeof setTimeout> | undefined;

  const scheduleCheck = async (
    trigger: 'save' | 'command' | 'startup',
    targetFolder?: vscode.WorkspaceFolder,
  ): Promise<void> => {
    if (runInProgress) {
      rerunRequested = true;
      return;
    }

    runInProgress = true;

    try {
      do {
        rerunRequested = false;
        await runCheck(trigger, diagnostics, output, targetFolder);
      } while (rerunRequested);
    } finally {
      runInProgress = false;
    }
  };

  context.subscriptions.push(vscode.commands.registerCommand(modulateCommand, async () => {
    const activeDoc = vscode.window.activeTextEditor?.document;
    const folder = activeDoc ? vscode.workspace.getWorkspaceFolder(activeDoc.uri) : undefined;
    await scheduleCheck('command', folder);
  }));

  context.subscriptions.push(vscode.workspace.onDidSaveTextDocument((document) => {
    if (document.languageId !== 'php' || shouldIgnoreSavedPath(document.uri.fsPath)) {
      return;
    }

    const folder = vscode.workspace.getWorkspaceFolder(document.uri);
    const config = vscode.workspace.getConfiguration('modulate', folder?.uri);
    const debounceMs = Math.max(0, config.get<number>('debounceMs', 400));

    if (debounceTimer) {
      clearTimeout(debounceTimer);
    }

    debounceTimer = setTimeout(() => {
      debounceTimer = undefined;
      void scheduleCheck('save', folder);
    }, debounceMs);
  }));

  context.subscriptions.push(vscode.languages.registerCodeActionsProvider(
    { language: 'php', scheme: 'file' },
    new ModulateCodeActionProvider(),
    { providedCodeActionKinds: [vscode.CodeActionKind.QuickFix] },
  ));

  context.subscriptions.push({
    dispose: () => {
      if (debounceTimer) {
        clearTimeout(debounceTimer);
      }
    },
  });

  void scheduleCheck('startup');
}

export function deactivate(): void {
  // No explicit cleanup required; subscriptions are disposed by VS Code.
}

class ModulateCodeActionProvider implements vscode.CodeActionProvider {
  provideCodeActions(
    _document: vscode.TextDocument,
    _range: vscode.Range | vscode.Selection,
    context: vscode.CodeActionContext,
  ): vscode.CodeAction[] {
    const actions: vscode.CodeAction[] = [];

    for (const diagnostic of context.diagnostics) {
      if (diagnostic.source !== diagnosticSource) {
        continue;
      }

      const action = new vscode.CodeAction(
        'Modulate: Re-run architecture check',
        vscode.CodeActionKind.QuickFix,
      );
      action.command = {
        command: modulateCommand,
        title: 'Run Modulate Architecture Check',
      };
      action.diagnostics = [diagnostic];
      actions.push(action);
      break;
    }

    return actions;
  }
}

function resolveLaravelWorkspaceFolder(preferred?: vscode.WorkspaceFolder): vscode.WorkspaceFolder | undefined {
  if (preferred && fs.existsSync(path.join(preferred.uri.fsPath, 'artisan'))) {
    return preferred;
  }

  const folders = vscode.workspace.workspaceFolders ?? [];
  for (const folder of folders) {
    if (fs.existsSync(path.join(folder.uri.fsPath, 'artisan'))) {
      return folder;
    }
  }

  return preferred ?? folders[0];
}

async function runCheck(
  trigger: 'save' | 'command' | 'startup',
  diagnostics: vscode.DiagnosticCollection,
  output: vscode.OutputChannel,
  preferredFolder?: vscode.WorkspaceFolder,
): Promise<void> {
  const workspaceFolder = resolveLaravelWorkspaceFolder(preferredFolder);

  if (!workspaceFolder) {
    diagnostics.clear();

    if (trigger === 'command') {
      void vscode.window.showWarningMessage('Modulate check requires an opened workspace folder.');
    }

    return;
  }

  if (!vscode.workspace.isTrusted) {
    diagnostics.clear();
    if (trigger === 'command') {
      void vscode.window.showWarningMessage('Modulate check is disabled in untrusted workspaces.');
    }
    return;
  }

  const artisanPath = path.join(workspaceFolder.uri.fsPath, 'artisan');
  if (!fs.existsSync(artisanPath)) {
    diagnostics.clear();
    if (trigger === 'command') {
      void vscode.window.showWarningMessage('No Laravel artisan file found in the workspace root.');
    }
    return;
  }

  let commandOutput = '';

  try {
    const config = vscode.workspace.getConfiguration('modulate', workspaceFolder.uri);
    const configuredCommand = config.get<string>('command', DEFAULT_COMMAND);
    const useAst = config.get<boolean>('useAst', true);
    const timeoutMs = config.get<number>('timeoutMs', 30000);
    commandOutput = await runModulateCheck(workspaceFolder.uri.fsPath, configuredCommand, useAst, timeoutMs);
  } catch (error) {
    diagnostics.clear();
    const message = error instanceof Error ? error.message : String(error);
    output.appendLine(`modulate:check failed: ${message}`);
    if (trigger === 'command') {
      void vscode.window.showErrorMessage(`Modulate check failed: ${message}`);
    }
    return;
  }

  const findings = parseCheckOutput(commandOutput);
  applyDiagnostics(diagnostics, workspaceFolder.uri.fsPath, findings);

  if (trigger === 'command') {
    const errorCount = findings.filter((item) => item.severity !== 'warning').length;
    const warningCount = findings.length - errorCount;

    if (findings.length > 0) {
      void vscode.window.showInformationMessage(
        `Modulate reported ${errorCount} violation(s) and ${warningCount} warning(s).`,
      );
      return;
    }

    if (looksLikeNoViolationOutput(commandOutput)) {
      void vscode.window.showInformationMessage('Modulate found no violations.');
      return;
    }

    output.appendLine('No JSON violation payload found in modulate:check output.');
    output.appendLine(commandOutput);
    void vscode.window.showWarningMessage(
      'Modulate check finished, but no JSON violations payload was detected. Ensure modulate:check supports --json output.',
    );
  }
}

async function runModulateCheck(
  workspaceRoot: string,
  configuredCommand: string,
  useAst: boolean,
  timeoutMs: number,
): Promise<string> {
  const spec = parseCommandSpec(configuredCommand, useAst);
  const controller = new AbortController();
  const safeTimeout = Number.isFinite(timeoutMs) && timeoutMs >= 1000 ? timeoutMs : 30000;
  const timer = setTimeout(() => controller.abort(), safeTimeout);

  try {
    const { stdout, stderr } = await execFileAsync(
      spec.binary,
      spec.args,
      {
        cwd: workspaceRoot,
        maxBuffer: 10 * 1024 * 1024,
        timeout: safeTimeout,
        signal: controller.signal,
      },
    );

    return [stdout, stderr].filter(Boolean).join('\n').trim();
  } catch (error) {
    if (isExecError(error)) {
      const output = [error.stdout, error.stderr].filter(Boolean).join('\n').trim();

      if (output.length > 0) {
        return output;
      }
    }

    throw error;
  } finally {
    clearTimeout(timer);
  }
}

function isExecError(error: unknown): error is ExecError {
  return typeof error === 'object' && error !== null && ('stdout' in error || 'stderr' in error);
}

function looksLikeNoViolationOutput(output: string): boolean {
  const normalized = output.toLowerCase();

  return normalized.includes('no violations detected')
    || normalized.includes('found 0 violation')
    || normalized.includes('"violations":[]')
    || normalized.includes('"violations": []');
}

function diagnosticRange(uri: vscode.Uri, line: number, column: number): vscode.Range {
  const startColumn = Math.max(0, column - 1);
  const openDoc = vscode.workspace.textDocuments.find((doc) => doc.uri.fsPath === uri.fsPath);
  if (openDoc && line < openDoc.lineCount) {
    const lineText = openDoc.lineAt(line).text;
    const endColumn = Math.max(startColumn + 1, lineText.length);
    return new vscode.Range(new vscode.Position(line, startColumn), new vscode.Position(line, endColumn));
  }

  return new vscode.Range(new vscode.Position(line, startColumn), new vscode.Position(line, startColumn + 1));
}

function applyDiagnostics(
  collection: vscode.DiagnosticCollection,
  workspaceRoot: string,
  violations: Violation[],
): void {
  collection.clear();

  const grouped = new Map<string, { uri: vscode.Uri; diagnostics: vscode.Diagnostic[] }>();

  for (const violation of violations) {
    const absoluteFile = resolveViolationFilePath(violation.file, workspaceRoot);
    const uri = vscode.Uri.file(absoluteFile);
    const line = Math.max(0, violation.line - 1);
    const severity = violation.severity === 'warning'
      ? vscode.DiagnosticSeverity.Warning
      : vscode.DiagnosticSeverity.Error;

    const diagnostic = new vscode.Diagnostic(
      diagnosticRange(uri, line, violation.column),
      formatViolationMessage(violation),
      severity,
    );

    diagnostic.source = diagnosticSource;
    diagnostic.code = violation.type;

    const bucket = grouped.get(uri.fsPath);

    if (bucket) {
      bucket.diagnostics.push(diagnostic);
      continue;
    }

    grouped.set(uri.fsPath, {
      uri,
      diagnostics: [diagnostic],
    });
  }

  for (const value of grouped.values()) {
    collection.set(value.uri, value.diagnostics);
  }
}
