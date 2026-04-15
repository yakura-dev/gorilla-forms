/**
 * Calculation Engine — tokenizer, parser (recursive descent), and evaluator.
 *
 * Evaluates formulas like: {field_abc} * 2 + round({field_def} / 100, 2)
 *
 * Supported:
 *   Operators: + - * / % ^ ( )
 *   Comparisons: > < >= <= == !=
 *   Functions: round, ceil, floor, min, max, abs, sqrt, avg, sum, count, if, datediff
 *   Field references: {field_xxx}
 *   Numbers and string literals
 */

// ─── Token Types ──────────────────────────────────────────

type TokenType =
  | 'NUMBER'
  | 'FIELD_REF'
  | 'OPERATOR'
  | 'COMPARISON'
  | 'PAREN_OPEN'
  | 'PAREN_CLOSE'
  | 'COMMA'
  | 'FUNCTION'
  | 'STRING'
  | 'EOF';

interface Token {
  type: TokenType;
  value: string;
}

// ─── AST Nodes ──────────────────────────────────────────

type ASTNode =
  | { type: 'number'; value: number }
  | { type: 'string'; value: string }
  | { type: 'field_ref'; fieldId: string }
  | { type: 'binary'; op: string; left: ASTNode; right: ASTNode }
  | { type: 'unary'; op: string; operand: ASTNode }
  | { type: 'call'; name: string; args: ASTNode[] };

// ─── Tokenizer ──────────────────────────────────────────

const FUNCTIONS = new Set([
  'round',
  'ceil',
  'floor',
  'min',
  'max',
  'abs',
  'sqrt',
  'avg',
  'sum',
  'count',
  'if',
  'datediff',
]);

function tokenize(formula: string): Token[] {
  const tokens: Token[] = [];
  let i = 0;

  while (i < formula.length) {
    const ch = formula[i];

    // Whitespace
    if (/\s/.test(ch)) {
      i++;
      continue;
    }

    // Field reference: {field_xxx}
    if (ch === '{') {
      const end = formula.indexOf('}', i);
      if (end === -1) throw new Error('Unterminated field reference');
      tokens.push({ type: 'FIELD_REF', value: formula.slice(i + 1, end) });
      i = end + 1;
      continue;
    }

    // String literal: "..."
    if (ch === '"') {
      const end = formula.indexOf('"', i + 1);
      if (end === -1) throw new Error('Unterminated string literal');
      tokens.push({ type: 'STRING', value: formula.slice(i + 1, end) });
      i = end + 1;
      continue;
    }

    // Number
    if (/\d/.test(ch) || (ch === '.' && i + 1 < formula.length && /\d/.test(formula[i + 1]))) {
      let num = '';
      while (i < formula.length && (/\d/.test(formula[i]) || formula[i] === '.')) {
        num += formula[i];
        i++;
      }
      tokens.push({ type: 'NUMBER', value: num });
      continue;
    }

    // Multi-char comparison operators
    if (ch === '>' || ch === '<' || ch === '=' || ch === '!') {
      if (i + 1 < formula.length && formula[i + 1] === '=') {
        tokens.push({ type: 'COMPARISON', value: ch + '=' });
        i += 2;
        continue;
      }
      if (ch === '>' || ch === '<') {
        tokens.push({ type: 'COMPARISON', value: ch });
        i++;
        continue;
      }
      if (ch === '=' && i + 1 < formula.length && formula[i + 1] === '=') {
        tokens.push({ type: 'COMPARISON', value: '==' });
        i += 2;
        continue;
      }
    }

    // Operators
    if ('+-*/%^'.includes(ch)) {
      tokens.push({ type: 'OPERATOR', value: ch });
      i++;
      continue;
    }

    // Parentheses
    if (ch === '(') {
      tokens.push({ type: 'PAREN_OPEN', value: '(' });
      i++;
      continue;
    }
    if (ch === ')') {
      tokens.push({ type: 'PAREN_CLOSE', value: ')' });
      i++;
      continue;
    }

    // Comma
    if (ch === ',') {
      tokens.push({ type: 'COMMA', value: ',' });
      i++;
      continue;
    }

    // Identifier (function name)
    if (/[a-zA-Z_]/.test(ch)) {
      let name = '';
      while (i < formula.length && /[a-zA-Z_0-9]/.test(formula[i])) {
        name += formula[i];
        i++;
      }
      if (FUNCTIONS.has(name.toLowerCase())) {
        tokens.push({ type: 'FUNCTION', value: name.toLowerCase() });
      } else {
        throw new Error(`Unknown identifier: ${name}`);
      }
      continue;
    }

    throw new Error(`Unexpected character: ${ch}`);
  }

  tokens.push({ type: 'EOF', value: '' });
  return tokens;
}

// ─── Parser (Recursive Descent with Precedence) ──────────

class Parser {
  private tokens: Token[];
  private pos = 0;

  constructor(tokens: Token[]) {
    this.tokens = tokens;
  }

  private peek(): Token {
    return this.tokens[this.pos];
  }

  private consume(expected?: TokenType): Token {
    const token = this.tokens[this.pos];
    if (expected && token.type !== expected) {
      throw new Error(`Expected ${expected}, got ${token.type} (${token.value})`);
    }
    this.pos++;
    return token;
  }

  parse(): ASTNode {
    const node = this.parseComparison();
    if (this.peek().type !== 'EOF') {
      throw new Error(`Unexpected token: ${this.peek().value}`);
    }
    return node;
  }

  // Comparison: > < >= <= == !=
  private parseComparison(): ASTNode {
    let left = this.parseAddition();
    while (this.peek().type === 'COMPARISON') {
      const op = this.consume().value;
      const right = this.parseAddition();
      left = { type: 'binary', op, left, right };
    }
    return left;
  }

  // Addition/subtraction
  private parseAddition(): ASTNode {
    let left = this.parseMultiplication();
    while (
      this.peek().type === 'OPERATOR' &&
      (this.peek().value === '+' || this.peek().value === '-')
    ) {
      const op = this.consume().value;
      const right = this.parseMultiplication();
      left = { type: 'binary', op, left, right };
    }
    return left;
  }

  // Multiplication/division/modulo
  private parseMultiplication(): ASTNode {
    let left = this.parseExponent();
    while (this.peek().type === 'OPERATOR' && '*/%'.includes(this.peek().value)) {
      const op = this.consume().value;
      const right = this.parseExponent();
      left = { type: 'binary', op, left, right };
    }
    return left;
  }

  // Exponent (right-associative)
  private parseExponent(): ASTNode {
    const base = this.parseUnary();
    if (this.peek().type === 'OPERATOR' && this.peek().value === '^') {
      this.consume();
      const exp = this.parseExponent(); // right-associative
      return { type: 'binary', op: '^', left: base, right: exp };
    }
    return base;
  }

  // Unary minus
  private parseUnary(): ASTNode {
    if (this.peek().type === 'OPERATOR' && this.peek().value === '-') {
      this.consume();
      const operand = this.parseUnary();
      return { type: 'unary', op: '-', operand };
    }
    return this.parsePrimary();
  }

  // Primary: number, field_ref, function call, parenthesized expression
  private parsePrimary(): ASTNode {
    const token = this.peek();

    if (token.type === 'NUMBER') {
      this.consume();
      return { type: 'number', value: parseFloat(token.value) };
    }

    if (token.type === 'STRING') {
      this.consume();
      return { type: 'string', value: token.value };
    }

    if (token.type === 'FIELD_REF') {
      this.consume();
      return { type: 'field_ref', fieldId: token.value };
    }

    if (token.type === 'FUNCTION') {
      return this.parseFunctionCall();
    }

    if (token.type === 'PAREN_OPEN') {
      this.consume();
      const node = this.parseComparison();
      this.consume('PAREN_CLOSE');
      return node;
    }

    throw new Error(`Unexpected token: ${token.type} (${token.value})`);
  }

  private parseFunctionCall(): ASTNode {
    const name = this.consume('FUNCTION').value;
    this.consume('PAREN_OPEN');

    const args: ASTNode[] = [];
    if (this.peek().type !== 'PAREN_CLOSE') {
      args.push(this.parseComparison());
      while (this.peek().type === 'COMMA') {
        this.consume();
        args.push(this.parseComparison());
      }
    }

    this.consume('PAREN_CLOSE');
    return { type: 'call', name, args };
  }
}

// ─── Evaluator ──────────────────────────────────────────

function evaluate(node: ASTNode, values: Record<string, unknown>): number | null {
  switch (node.type) {
    case 'number':
      return node.value;

    case 'string':
      return null; // strings used as function args, not numeric

    case 'field_ref': {
      const val = values[node.fieldId];
      if (val === undefined || val === null || val === '') return null;
      const num = Number(val);
      return isNaN(num) ? null : num;
    }

    case 'unary': {
      const operand = evaluate(node.operand, values);
      if (operand === null) return null;
      if (node.op === '-') return -operand;
      return operand;
    }

    case 'binary': {
      const left = evaluate(node.left, values);
      const right = evaluate(node.right, values);

      // Comparisons: return 1 (true) or 0 (false)
      if (['>', '<', '>=', '<=', '==', '!='].includes(node.op)) {
        if (left === null || right === null) return 0;
        switch (node.op) {
          case '>':
            return left > right ? 1 : 0;
          case '<':
            return left < right ? 1 : 0;
          case '>=':
            return left >= right ? 1 : 0;
          case '<=':
            return left <= right ? 1 : 0;
          case '==':
            return left === right ? 1 : 0;
          case '!=':
            return left !== right ? 1 : 0;
        }
      }

      if (left === null || right === null) return null;

      switch (node.op) {
        case '+':
          return left + right;
        case '-':
          return left - right;
        case '*':
          return left * right;
        case '/':
          return right === 0 ? null : left / right;
        case '%':
          return right === 0 ? null : left % right;
        case '^':
          return Math.pow(left, right);
        default:
          return null;
      }
    }

    case 'call':
      return evaluateFunction(node.name, node.args, values);
  }
}

function evaluateFunction(
  name: string,
  args: ASTNode[],
  values: Record<string, unknown>,
): number | null {
  const evalArgs = () => args.map((a) => evaluate(a, values));
  const nonNull = (nums: (number | null)[]) => nums.filter((n): n is number => n !== null);

  switch (name) {
    case 'round': {
      const [val, decimals] = evalArgs();
      if (val === null) return null;
      const d = decimals ?? 0;
      const factor = Math.pow(10, d);
      return Math.round(val * factor) / factor;
    }

    case 'ceil': {
      const [val] = evalArgs();
      return val === null ? null : Math.ceil(val);
    }

    case 'floor': {
      const [val] = evalArgs();
      return val === null ? null : Math.floor(val);
    }

    case 'abs': {
      const [val] = evalArgs();
      return val === null ? null : Math.abs(val);
    }

    case 'sqrt': {
      const [val] = evalArgs();
      return val === null || val < 0 ? null : Math.sqrt(val);
    }

    case 'min': {
      const nums = nonNull(evalArgs());
      return nums.length === 0 ? null : Math.min(...nums);
    }

    case 'max': {
      const nums = nonNull(evalArgs());
      return nums.length === 0 ? null : Math.max(...nums);
    }

    case 'sum': {
      const nums = nonNull(evalArgs());
      return nums.length === 0 ? null : nums.reduce((a, b) => a + b, 0);
    }

    case 'avg': {
      const nums = nonNull(evalArgs());
      return nums.length === 0 ? null : nums.reduce((a, b) => a + b, 0) / nums.length;
    }

    case 'count': {
      const nums = nonNull(evalArgs());
      return nums.length;
    }

    case 'if': {
      if (args.length < 3) throw new Error('if() requires 3 arguments');
      const condition = evaluate(args[0], values);
      if (condition === null) return null;
      return condition !== 0 ? evaluate(args[1], values) : evaluate(args[2], values);
    }

    case 'datediff': {
      // datediff({date1}, {date2}, "days"|"months"|"years")
      if (args.length < 3) throw new Error('datediff() requires 3 arguments');
      const d1Value = args[0].type === 'field_ref' ? values[args[0].fieldId] : null;
      const d2Value = args[1].type === 'field_ref' ? values[args[1].fieldId] : null;
      const unitNode = args[2];
      const unit = unitNode.type === 'string' ? unitNode.value : 'days';

      if (!d1Value || !d2Value) return null;

      const date1 = new Date(String(d1Value));
      const date2 = new Date(String(d2Value));

      if (isNaN(date1.getTime()) || isNaN(date2.getTime())) return null;

      const diffMs = date2.getTime() - date1.getTime();

      switch (unit) {
        case 'days':
          return Math.floor(diffMs / (1000 * 60 * 60 * 24));
        case 'months':
          return (
            (date2.getFullYear() - date1.getFullYear()) * 12 + (date2.getMonth() - date1.getMonth())
          );
        case 'years':
          return date2.getFullYear() - date1.getFullYear();
        default:
          return Math.floor(diffMs / (1000 * 60 * 60 * 24));
      }
    }

    default:
      throw new Error(`Unknown function: ${name}`);
  }
}

// ─── Public API ──────────────────────────────────────────

/**
 * Parse a formula string into an AST. Throws on syntax error.
 */
export function parseFormula(formula: string): ASTNode {
  const tokens = tokenize(formula);
  const parser = new Parser(tokens);
  return parser.parse();
}

/**
 * Evaluate a pre-parsed formula AST against form values.
 * Returns a number or null (if any referenced field is empty).
 */
export function evaluateFormula(ast: ASTNode, values: Record<string, unknown>): number | null {
  return evaluate(ast, values);
}

/**
 * Parse and evaluate a formula in one call. Caches the AST internally.
 */
const astCache = new Map<string, ASTNode>();

export function calculate(formula: string, values: Record<string, unknown>): number | null {
  try {
    let ast = astCache.get(formula);
    if (!ast) {
      ast = parseFormula(formula);
      astCache.set(formula, ast);
    }
    return evaluateFormula(ast, values);
  } catch {
    return null;
  }
}

/**
 * Extract all field IDs referenced in a formula.
 */
export function extractFieldRefs(formula: string): string[] {
  const refs: string[] = [];
  const regex = /\{([^}]+)\}/g;
  let match;
  while ((match = regex.exec(formula)) !== null) {
    refs.push(match[1]);
  }
  return refs;
}
