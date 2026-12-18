<?php
/**
 * Code Highlighter
 *
 * A small, dependency-free syntax tokenizer for the core/code block. It runs on the server when
 * the block renders, so saved block markup is untouched and no script is needed on the page.
 * Colours come from CSS classes (`aegis-tok-*`) that use theme tokens.
 *
 * @package    Aegis\Framework\BlockSettings
 * @since      1.1.1
 * @author     Atmostfear Entertainment
 */

declare( strict_types=1 );

namespace Aegis\Framework\BlockSettings;

use function array_key_exists;
use function implode;
use function in_array;
use function mb_strlen;
use function preg_match;
use function preg_quote;
use function strtolower;

/**
 * Splits code into typed tokens.
 */
final class CodeHighlighter {

	/** Longest code (in characters) that is highlighted; longer blocks are shown plain. */
	public const MAX_LENGTH = 30000;

	/**
	 * Languages offered in the editor: slug => [ label, rule set ].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const LANGUAGES = [
		'php'        => [ 'PHP', 'php' ],
		'javascript' => [ 'JavaScript', 'js' ],
		'typescript' => [ 'TypeScript', 'js' ],
		'jsx'        => [ 'JSX', 'js' ],
		'react'      => [ 'React', 'js' ],
		'mermaid'    => [ 'Mermaid', 'mermaid' ],
		'tsx'        => [ 'TSX', 'js' ],
		'json'       => [ 'JSON', 'json' ],
		'html'       => [ 'HTML', 'html' ],
		'xml'        => [ 'XML', 'html' ],
		'svg'        => [ 'SVG', 'html' ],
		'css'        => [ 'CSS', 'css' ],
		'scss'       => [ 'SCSS', 'css' ],
		'less'       => [ 'Less', 'css' ],
		'bash'       => [ 'Bash', 'shell' ],
		'sh'         => [ 'Shell', 'shell' ],
		'zsh'        => [ 'Zsh', 'shell' ],
		'dash'       => [ 'Dash', 'shell' ],
		'fish'       => [ 'Fish', 'shell' ],
		'console'    => [ 'Terminal', 'console' ],
		'git'        => [ 'Git', 'git' ],
		'npm'        => [ 'npm', 'npm' ],
		'nginx'      => [ 'Nginx', 'nginx' ],
		'apache'     => [ 'Apache', 'apache' ],
		'graphql'    => [ 'GraphQL', 'graphql' ],
		'powershell' => [ 'PowerShell', 'powershell' ],
		'batch'      => [ 'Batch / CMD', 'batch' ],
		'sql'        => [ 'SQL', 'sql' ],
		'python'     => [ 'Python', 'python' ],
		'ruby'       => [ 'Ruby', 'python' ],
		'yaml'       => [ 'YAML', 'yaml' ],
		'ini'        => [ 'INI', 'yaml' ],
		'toml'       => [ 'TOML', 'yaml' ],
		'diff'       => [ 'Diff', 'diff' ],
		'dir'        => [ 'Directory tree', 'dir' ],
		'markdown'   => [ 'Markdown', 'markdown' ],
		'dockerfile' => [ 'Dockerfile', 'dockerfile' ],
		'java'       => [ 'Java', 'c' ],
		'c'          => [ 'C', 'c' ],
		'cicd'       => [ 'CI/CD', 'cicd' ],
		'cpp'        => [ 'C++', 'c' ],
		'csharp'     => [ 'C#', 'c' ],
		'go'         => [ 'Go', 'c' ],
		'rust'       => [ 'Rust', 'c' ],
		'kotlin'     => [ 'Kotlin', 'c' ],
		'swift'      => [ 'Swift', 'c' ],
	];

	/**
	 * Other names for a language: alias => slug.
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = [
		'js'     => 'javascript',
		'mjs'    => 'javascript',
		'gitignore' => 'git',
		'ci'     => 'cicd',
		'cd'     => 'cicd',
		'pipeline' => 'cicd',
		'workflow' => 'cicd',
		'github-actions' => 'cicd',
		'gitlab-ci' => 'cicd',
		'actions' => 'cicd',
		'md'     => 'markdown',
		'mdx'    => 'markdown',
		'tree'   => 'dir',
		'directory' => 'dir',
		'folder' => 'dir',
		'filetree' => 'dir',
		'yarn'   => 'npm',
		'pnpm'   => 'npm',
		'htaccess' => 'apache',
		'apache2' => 'apache',
		'gql'    => 'graphql',
		'reactjs' => 'react',
		'mmd'    => 'mermaid',
		'ts'     => 'typescript',
		'jsonc'  => 'json',
		'vue'    => 'html',
		'shell'  => 'sh',
		'terminal' => 'console',
		'ps1'    => 'powershell',
		'pwsh'   => 'powershell',
		'cmd'    => 'batch',
		'bat'    => 'batch',
		'mysql'  => 'sql',
		'py'     => 'python',
		'rb'     => 'ruby',
		'yml'    => 'yaml',
		'patch'  => 'diff',
		'docker' => 'dockerfile',
		'cs'     => 'csharp',
		'c++'    => 'cpp',
		'c#'     => 'csharp',
		'rs'     => 'rust',
		'kt'     => 'kotlin',
		'golang' => 'go',
	];

	/**
	 * Languages offered in the editor: slug => label.
	 *
	 * @return array<string, string>
	 */
	public static function languages(): array {
		$labels = array_map( static fn( array $entry ): string => $entry[0], self::LANGUAGES );

		uasort( $labels, 'strcasecmp' );

		return $labels;
	}

	/**
	 * Every language name and alias with the rule set it uses.
	 *
	 * @return array<string, string>
	 */
	public static function alias_map(): array {
		$map = [];

		foreach ( self::LANGUAGES as $slug => $entry ) {
			$map[ $slug ] = $entry[1];
		}

		foreach ( self::ALIASES as $alias => $slug ) {
			$map[ $alias ] = self::LANGUAGES[ $slug ][1];
		}

		return $map;
	}

	/**
	 * The display name of a language ("typescript" or "ts" gives "TypeScript"); the input when unknown.
	 *
	 * @param string $language Language name or alias.
	 */
	public static function label( string $language ): string {
		$key = strtolower( $language );
		$key = self::ALIASES[ $key ] ?? $key;

		return self::LANGUAGES[ $key ][0] ?? $language;
	}

	/**
	 * The rule set for a language name, or '' when it is not supported.
	 *
	 * @param string $language Language name or alias.
	 */
	public static function resolve( string $language ): string {
		return self::alias_map()[ strtolower( $language ) ] ?? '';
	}

	/**
	 * Tokenize code.
	 *
	 * @param string $code     Plain code.
	 * @param string $language Language name or alias.
	 *
	 * @return array<int, array{0: string, 1: string}>|null Tokens as [type, text]; null when not highlightable.
	 */
	public static function tokenize( string $code, string $language ): ?array {
		$set = self::resolve( $language );

		if ( $set === '' || mb_strlen( $code ) > self::MAX_LENGTH ) {
			return null;
		}

		$rules  = self::rules( $set );
		$tokens = [];
		$length = strlen( $code );
		$pos    = 0;
		$plain  = '';

		while ( $pos < $length ) {
			$hit = null;

			foreach ( $rules as [ $type, $regex ] ) {
				if ( preg_match( $regex, $code, $m, 0, $pos ) === 1 && $m[0] !== '' ) {
					$hit = [ $type, $m[0] ];
					break;
				}
			}

			if ( $hit === null ) {
				$m = [];

				if ( preg_match( '/\G(?:\w+|[ \t]+|\r?\n|.)/su', $code, $m, 0, $pos ) !== 1 || $m[0] === '' ) {
					$m = [ $code[ $pos ] ];
				}

				$plain .= $m[0];
				$pos   += strlen( $m[0] );
				continue;
			}

			if ( $plain !== '' ) {
				$tokens[] = [ '', $plain ];
				$plain    = '';
			}

			$tokens[] = $hit;
			$pos     += strlen( $hit[1] );
		}

		if ( $plain !== '' ) {
			$tokens[] = [ '', $plain ];
		}

		return $tokens;
	}

	/**
	 * The rule sets in a form the editor script can compile (JavaScript regular expressions),
	 * so the editor preview colours code the same way the front end does.
	 *
	 * @return array{aliases: array<string, string>, rules: array<string, array<int, array{0: string, 1: string, 2: string}>>}
	 */
	public static function export(): array {
		$aliases = self::alias_map();

		$rules = [];

		foreach ( array_unique( array_values( $aliases ) ) as $set ) {
			foreach ( self::rules( $set ) as [ $type, $regex ] ) {
				$end   = strrpos( $regex, '/' );
				$flags = substr( $regex, $end + 1 );
				$src   = substr( $regex, 1, $end - 1 );
				$src   = (string) preg_replace( '/^\\\\G/', '', $src );
				$src   = str_replace( '\z', '(?![\s\S])', (string) $src );

				$rules[ $set ][] = [ $type, $src, str_replace( 'u', '', $flags ) ];
			}
		}

		return [
			'aliases' => $aliases,
			'rules'   => $rules,
		];
	}

	/**
	 * Words as an anchored, whole-word alternation.
	 *
	 * @param array<int, string> $words Words.
	 * @param string             $flags Regex flags.
	 */
	private static function words( array $words, string $flags = '' ): string {
		$quoted = [];

		foreach ( $words as $word ) {
			$quoted[] = preg_quote( $word, '/' );
		}

		return '/\G(?:' . implode( '|', $quoted ) . ')\b/' . $flags;
	}

	/**
	 * Ordered [type, regex] rules for a rule set.
	 *
	 * @param string $set Rule set.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function rules( string $set ): array {
		$c_comment = [ 'comment', '/\G(?:\/\/[^\n]*|\/\*.*?(?:\*\/|\z))/s' ];
		$string    = [ 'string', '/\G(?:"(?:\\\\.|[^"\\\\])*"?|\'(?:\\\\.|[^\'\\\\])*\'?)/s' ];
		$template  = [ 'string', '/\G`(?:\\\\.|[^`\\\\])*`?/s' ];
		$number    = [ 'number', '/\G(?:0x[0-9a-f]+|\d+(?:\.\d+)?(?:e[+-]?\d+)?)\b/i' ];
		$hash      = [ 'comment', '/\G#[^\n]*/' ];

		switch ( $set ) {
			case 'php':
				return [
					[ 'comment', '/\G(?:\/\/[^\n]*|#(?!\[)[^\n]*|\/\*.*?(?:\*\/|\z))/s' ],
					$string,
					[ 'keyword', '/\G(?:<\?php|<\?=|\?>)/' ],
					[ 'variable', '/\G\$\w+/' ],
					[ 'keyword', self::words( [ 'abstract', 'and', 'array', 'as', 'break', 'case', 'catch', 'class', 'clone', 'const', 'continue', 'declare', 'default', 'do', 'echo', 'else', 'elseif', 'enum', 'extends', 'final', 'finally', 'fn', 'for', 'foreach', 'function', 'global', 'if', 'implements', 'include', 'include_once', 'instanceof', 'interface', 'match', 'namespace', 'new', 'or', 'private', 'protected', 'public', 'readonly', 'require', 'require_once', 'return', 'static', 'switch', 'throw', 'trait', 'try', 'use', 'while', 'yield' ] ) ],
					[ 'number', '/\G(?:true|false|null|TRUE|FALSE|NULL)\b/' ],
					$number,
				];

			case 'js':
				return [
					$c_comment,
					$string,
					$template,
					[ 'keyword', self::words( [ 'as', 'async', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'default', 'delete', 'do', 'else', 'enum', 'export', 'extends', 'finally', 'for', 'from', 'function', 'if', 'implements', 'import', 'in', 'instanceof', 'interface', 'let', 'new', 'of', 'private', 'protected', 'public', 'readonly', 'return', 'static', 'super', 'switch', 'this', 'throw', 'try', 'type', 'typeof', 'var', 'void', 'while', 'yield' ] ) ],
					[ 'number', '/\G(?:true|false|null|undefined|NaN)\b/' ],
					$number,
				];

			case 'json':
				return [
					[ 'attr', '/\G"(?:\\\\.|[^"\\\\])*"(?=\s*:)/' ],
					$string,
					[ 'number', '/\G(?:true|false|null)\b/' ],
					[ 'number', '/\G-?\d+(?:\.\d+)?(?:e[+-]?\d+)?\b/i' ],
				];

			case 'html':
				return [
					[ 'comment', '/\G<!--.*?(?:-->|\z)/s' ],
					[ 'tag', '/\G<\/?[A-Za-z][\w:.-]*/' ],
					[ 'tag', '/\G\??\/?>/' ],
					[ 'attr', '/\G[\w:@.-]+(?=\s*=)/' ],
					$string,
				];

			case 'css':
				return [
					[ 'comment', '/\G(?:\/\*.*?(?:\*\/|\z)|\/\/[^\n]*)/s' ],
					$string,
					[ 'keyword', '/\G@[\w-]+/' ],
					[ 'variable', '/\G--[\w-]+/' ],
					[ 'attr', '/\G-?[a-z][\w-]*(?=\s*:(?!:))/i' ],
					[ 'number', '/\G(?:#[0-9a-f]{3,8}\b|-?\d*\.?\d+(?:px|em|rem|%|vh|vw|vmin|vmax|ch|s|ms|deg|fr)?)/i' ],
				];

			case 'shell':
				return [
					$hash,
					$string,
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|\w+|\(|[?#@*!$0-9])/' ],
					[ 'keyword', self::words( [ 'if', 'then', 'else', 'elif', 'fi', 'for', 'while', 'do', 'done', 'case', 'esac', 'function', 'in', 'return', 'export', 'local', 'sudo', 'cd', 'echo' ] ) ],
					[ 'attr', '/\G(?<=\s)--?[A-Za-z][\w-]*/' ],
					$number,
				];

			case 'console':
				return [
					[ 'keyword', '/\G(?<=^|\n)[ \t]*(?:[$#>%]|PS [^>\n]*>|\w+@[\w.-]+[:~][^\n$#]*[$#])(?=\s)/' ],
					[ 'comment', '/\G(?<=^|\s)#[^\n]*/' ],
					$string,
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|\w+)/' ],
					[ 'attr', '/\G(?<=\s)--?[A-Za-z][\w-]*/' ],
					$number,
				];

			case 'git':
				return [
					[ 'keyword', '/\G(?<=^|\n)[ \t]*[$>][ \t]/' ],
					[ 'comment', '/\G(?<=^|\s)#[^\n]*/' ],
					$string,
					[ 'keyword', '/\G(?:git|gh)\b/' ],
					[ 'type', self::words( [ 'add', 'am', 'apply', 'archive', 'bisect', 'blame', 'branch', 'bundle', 'checkout', 'cherry-pick', 'clean', 'clone', 'commit', 'config', 'describe', 'diff', 'fetch', 'format-patch', 'gc', 'grep', 'init', 'log', 'merge', 'mv', 'pull', 'push', 'rebase', 'reflog', 'remote', 'reset', 'restore', 'revert', 'rm', 'shortlog', 'show', 'stash', 'status', 'submodule', 'switch', 'tag', 'worktree' ] ) ],
					[ 'attr', '/\G(?<=\s)--?[A-Za-z][\w-]*/' ],
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|\w+)/' ],
					[ 'number', '/\G\b[0-9a-f]{7,40}\b/' ],
					$number,
				];

			case 'npm':
				return [
					[ 'keyword', '/\G(?<=^|\n)[ \t]*[$>][ \t]/' ],
					[ 'comment', '/\G(?<=^|\s)#[^\n]*/' ],
					$string,
					[ 'keyword', self::words( [ 'npm', 'npx', 'yarn', 'pnpm', 'bun', 'node', 'corepack' ] ) ],
					[ 'type', self::words( [ 'install', 'i', 'add', 'remove', 'uninstall', 'update', 'upgrade', 'run', 'start', 'test', 'build', 'publish', 'init', 'ci', 'audit', 'link', 'exec', 'dlx', 'create', 'login', 'version', 'pack', 'outdated', 'ls', 'list', 'cache', 'config', 'dev' ] ) ],
					[ 'attr', '/\G(?<=\s)--?[A-Za-z][\w-]*/' ],
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|\w+)/' ],
					[ 'variable', '/\G@[\w-]+\/[\w.-]+/' ],
					$number,
				];

			case 'nginx':
				return [
					$hash,
					$string,
					[ 'variable', '/\G\$\w+/' ],
					[ 'keyword', '/\G(?<=^|\n|[{;])[ \t]*(?:server|location|upstream|http|events|if|map|types|include|listen|server_name|root|index|alias|return|rewrite|try_files|proxy_pass|proxy_set_header|proxy_redirect|fastcgi_pass|fastcgi_param|fastcgi_index|ssl_certificate|ssl_certificate_key|ssl_protocols|ssl_ciphers|add_header|expires|gzip|access_log|error_log|client_max_body_size|worker_processes|worker_connections|keepalive_timeout|sendfile|charset|error_page|deny|allow|auth_basic|auth_basic_user_file|limit_req|limit_conn|set|log_format|resolver|user|pid)\b/' ],
					[ 'attr', '/\G(?<=\s)[~*^]+(?=\s)/' ],
					[ 'number', '/\G\b\d+(?:\.\d+)?[kmgsmhdw]?\b/i' ],
					[ 'type', self::words( [ 'on', 'off', 'default_server', 'ssl', 'http2', 'always', 'public', 'private', 'last', 'break', 'permanent', 'redirect' ] ) ],
				];

			case 'apache':
				return [
					$hash,
					$string,
					[ 'tag', '/\G<\/?[A-Za-z][\w:.-]*/' ],
					[ 'tag', '/\G>/' ],
					[ 'keyword', '/\G(?<=^|\n)[ \t]*[A-Z][A-Za-z]+(?=[ \t])/' ],
					[ 'variable', '/\G(?:%\{[^}\n]*\}|\$\d+|%\d+)/' ],
					[ 'attr', '/\G(?<=\s)\[[A-Za-z,=:!*.\/-]+\]/' ],
					[ 'type', self::words( [ 'on', 'off', 'All', 'None', 'Indexes', 'FollowSymLinks', 'ExecCGI', 'Require', 'Allow', 'Deny' ] ) ],
					$number,
				];

			case 'graphql':
				return [
					$hash,
					[ 'string', '/\G(?:"""(?:.|\n)*?(?:"""|\z)|"(?:\\\\.|[^"\\\\\n])*"?)/' ],
					[ 'keyword', self::words( [ 'query', 'mutation', 'subscription', 'fragment', 'on', 'type', 'input', 'enum', 'interface', 'union', 'scalar', 'schema', 'extend', 'directive', 'implements', 'repeatable' ] ) ],
					[ 'variable', '/\G\$\w+/' ],
					[ 'attr', '/\G@\w+/' ],
					[ 'number', '/\G(?:true|false|null)\b/' ],
					[ 'type', '/\G\b[A-Z]\w*\b/' ],
					$number,
				];
			case 'dir':
				return [
					[ 'comment', '/\G(?:(?:│|├|└|─)+|(?:\||`|\+|\\\\)-+|\|(?=\s))/' ],
					[ 'comment', '/\G(?:#|<--|←|\/\/)[^\n]*/' ],
					[ 'keyword', '/\G[^\s│├└─\/]+\/(?=\s|$)/' ],
					[ 'attr', '/\G(?<=\w)\.[A-Za-z0-9]{1,8}(?=\s|$)/' ],
					[ 'type', '/\G(?<=^|\n)[.\w@~-]+\/?(?=\s*\n|\s*$)/' ],
				];

			case 'markdown':
				return [
					[ 'keyword', '/\G(?<=^|\n)#{1,6}[ \t][^\n]*/' ],
					[ 'type', '/\G(?<=^|\n)[ \t]*(?:```|~~~)[^\n]*/' ],
					[ 'comment', '/\G(?<=^|\n)[ \t]*>[^\n]*/' ],
					[ 'string', '/\G`[^`\n]+`/' ],
					[ 'attr', '/\G!?\[[^\]\n]*\]\([^)\n]*\)/' ],
					[ 'variable', '/\G(?:\*\*[^*\n]+\*\*|__[^_\n]+__)/' ],
					[ 'type', '/\G(?:\*[^*\n]+\*|_[^_\n]+_)/' ],
					[ 'keyword', '/\G(?<=^|\n)[ \t]*(?:[-*+]|\d+\.)(?=[ \t])/' ],
					[ 'comment', '/\G(?<=^|\n)(?:-{3,}|\*{3,}|_{3,})(?=\s*(?:\n|$))/' ],
					[ 'tag', '/\G<\/?[A-Za-z][^>\n]*>/' ],
				];
			case 'cicd':
				return [
					[ 'comment', '/\G#[^\n]*/' ],
					[ 'variable', '/\G(?:\$\{\{.*?\}\}|\$\{[A-Za-z_][\w.]*\}|\$[A-Z_][A-Z0-9_]*)/' ],
					[ 'string', '/\G(?:"(?:\\\\.|[^"\\\\\n])*"?|\'(?:\'\'|[^\'\n])*\'?)/' ],
					[ 'keyword', '/\G(?<=^|\n)[ \t-]*(?:name|on|jobs|steps|uses|run|with|env|needs|if|runs-on|strategy|matrix|permissions|concurrency|defaults|outputs|timeout-minutes|continue-on-error|working-directory|shell|stages|stage|script|before_script|after_script|image|services|variables|only|except|rules|when|artifacts|cache|extends|include|trigger|retry|tags|environment|pipeline|pipelines|steps|step|branches|deploy|build|test|pool|vmImage|trigger|resources|task|displayName|jobs|job|workflow|agent|node|stage|sh|post)(?=\s*:)/' ],
					[ 'attr', '/\G(?<=^|\n)[ \t-]*[\w.\/-]+(?=\s*:)/' ],
					[ 'type', '/\G(?<=uses:[ \t])[\w.\/-]+(?:@[\w.-]+)?/' ],
					[ 'number', '/\G(?:true|false|null|yes|no|on|off)\b/i' ],
					[ 'number', '/\G(?:0x[0-9a-f]+|\d+(?:\.\d+)?)\b/i' ],
				];
			case 'powershell':
				return [
					[ 'comment', '/\G(?:<#.*?(?:#>|(?![\s\S]))|#[^\n]*)/s' ],
					[ 'string', '/\G(?:@"(?:.|\n)*?(?:"@|(?![\s\S]))|"(?:`.|[^"`])*"?|\'(?:\'\'|[^\'])*\'?)/' ],
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|[\w:]+)/' ],
					[ 'keyword', self::words( [ 'if', 'else', 'elseif', 'switch', 'foreach', 'for', 'while', 'do', 'until', 'function', 'param', 'begin', 'process', 'end', 'return', 'try', 'catch', 'finally', 'throw', 'break', 'continue', 'in', 'class', 'using' ], 'i' ) ],
					[ 'type', '/\G[A-Z][a-z]+-[A-Za-z]+\b/' ],
					[ 'attr', '/\G(?<=\s)-[A-Za-z][\w-]*/' ],
					$number,
				];

			case 'batch':
				return [
					[ 'comment', '/\G(?:(?<=^|\n)[ \t]*(?:rem\b|::)[^\n]*)/i' ],
					$string,
					[ 'variable', '/\G(?:%[\w~:*.-]+%?|![\w]+!)/' ],
					[ 'keyword', self::words( [ 'echo', 'set', 'if', 'else', 'for', 'in', 'do', 'goto', 'call', 'exit', 'pause', 'cd', 'copy', 'del', 'dir', 'md', 'mkdir', 'move', 'start', 'setlocal', 'endlocal', 'exist', 'not', 'errorlevel', 'off', 'on' ], 'i' ) ],
					[ 'attr', '/\G(?<=\s)\/[A-Za-z?][\w-]*/' ],
					[ 'type', '/\G:\w+/' ],
					$number,
				];

			case 'dockerfile':
				return [
					$hash,
					$string,
					[ 'keyword', '/\G(?<=^|\n)[ \t]*(?:FROM|RUN|CMD|LABEL|MAINTAINER|EXPOSE|ENV|ADD|COPY|ENTRYPOINT|VOLUME|USER|WORKDIR|ARG|ONBUILD|STOPSIGNAL|HEALTHCHECK|SHELL)\b/i' ],
					[ 'variable', '/\G\$(?:\{[^}\n]*\}|\w+)/' ],
					[ 'attr', '/\G(?<=\s)--[A-Za-z][\w-]*/' ],
					$number,
				];

			case 'mermaid':
				return [
					[ 'comment', '/\G%%[^\n]*/' ],
					$string,
					[ 'keyword', '/\G(?<=^|\n)[ \t]*(?:graph|flowchart|sequenceDiagram|classDiagram|stateDiagram(?:-v2)?|erDiagram|journey|gantt|pie|gitGraph|mindmap|timeline|quadrantChart|requirementDiagram|subgraph|end|participant|actor|loop|alt|else|opt|par|and|rect|note|title|section|class|state|direction|dateFormat|axisFormat)\b/' ],
					[ 'keyword', '/\G\b(?:TD|TB|BT|RL|LR)\b/' ],
					[ 'attr', '/\G(?:<?[-=.]+(?:>>?|x|o)?|~~~|\|[^|\n]*\|)/' ],
					[ 'string', '/\G(?:\[[^\]\n]*\]|\([^)\n]*\)|\{[^}\n]*\})/' ],
					$number,
				];

			case 'sql':
				return [
					[ 'comment', '/\G(?:--[^\n]*|\/\*.*?(?:\*\/|\z))/s' ],
					$string,
					[ 'keyword', self::words( [ 'select', 'from', 'where', 'and', 'or', 'not', 'insert', 'into', 'values', 'update', 'set', 'delete', 'create', 'table', 'alter', 'drop', 'index', 'join', 'inner', 'left', 'right', 'outer', 'on', 'group', 'by', 'order', 'having', 'limit', 'offset', 'as', 'distinct', 'union', 'in', 'is', 'like', 'between', 'case', 'when', 'then', 'else', 'end', 'primary', 'key', 'default', 'asc', 'desc' ], 'i' ) ],
					[ 'number', '/\G(?:null|true|false)\b/i' ],
					$number,
				];

			case 'python':
				return [
					$hash,
					[ 'string', '/\G(?:"""(?:.|\n)*?(?:"""|\z)|\'\'\'(?:.|\n)*?(?:\'\'\'|\z))/' ],
					$string,
					[ 'keyword', self::words( [ 'and', 'as', 'assert', 'async', 'await', 'begin', 'break', 'class', 'continue', 'def', 'del', 'do', 'elif', 'else', 'end', 'except', 'finally', 'for', 'from', 'global', 'if', 'import', 'in', 'is', 'lambda', 'module', 'nil', 'not', 'or', 'pass', 'raise', 'require', 'return', 'self', 'then', 'try', 'unless', 'while', 'with', 'yield' ] ) ],
					[ 'number', '/\G(?:True|False|None|true|false)\b/' ],
					$number,
				];

			case 'yaml':
				return [
					[ 'comment', '/\G[#;][^\n]*/' ],
					[ 'attr', '/\G(?<=^|\n)[ \t-]*[\w.\/-]+(?=\s*[:=])/' ],
					$string,
					[ 'number', '/\G(?:true|false|null|yes|no|on|off)\b/i' ],
					$number,
				];

			case 'diff':
				return [
					[ 'deleted', '/\G(?<=^|\n)-[^\n]*/' ],
					[ 'inserted', '/\G(?<=^|\n)\+[^\n]*/' ],
					[ 'keyword', '/\G(?<=^|\n)(?:@@[^\n]*|diff [^\n]*|index [^\n]*)/' ],
				];

			case 'c':
			default:
				return [
					$c_comment,
					$string,
					$template,
					[ 'keyword', self::words( [ 'abstract', 'as', 'break', 'case', 'catch', 'chan', 'class', 'const', 'continue', 'default', 'defer', 'do', 'else', 'enum', 'extends', 'final', 'finally', 'fn', 'for', 'func', 'go', 'if', 'impl', 'implements', 'import', 'interface', 'let', 'match', 'mod', 'mut', 'namespace', 'new', 'package', 'private', 'protected', 'public', 'pub', 'return', 'static', 'struct', 'switch', 'this', 'throw', 'throws', 'trait', 'try', 'type', 'use', 'using', 'var', 'void', 'while' ] ) ],
					[ 'type', self::words( [ 'int', 'long', 'short', 'float', 'double', 'char', 'bool', 'boolean', 'string', 'byte', 'u8', 'u32', 'u64', 'i32', 'i64', 'usize' ] ) ],
					[ 'number', '/\G(?:true|false|null|nil|None)\b/' ],
					$number,
				];
		}
	}
}
