const path = require('path');

module.exports = {
  entry: './src/index.js',
  output: {
    path: path.resolve(__dirname, 'dist'),
    filename: 'afm-react-admin.js',
    chunkFilename: '[name].[contenthash:8].chunk.js',
    clean: true,
  },
  module: {
    rules: [
      {
        test: /\.(js|jsx)$/,
        exclude: /node_modules/,
        use: {
          loader: require.resolve('babel-loader'),
          options: {
            presets: [
              require.resolve('@babel/preset-env'),
              [require.resolve('@babel/preset-react'), { runtime: 'automatic' }],
            ],
          },
        },
      },
      {
        test: /\.css$/,
        use: ['style-loader', 'css-loader'],
      },
    ],
  },
  externals: [
    function externalizeReact({ request }, callback) {
      if (request === 'react/jsx-runtime') {
        return callback(null, 'ReactJSXRuntime');
      }
      if (request === 'react') {
        return callback(null, 'React');
      }
      if (request === 'react-dom/client') {
        return callback(null, ['ReactDOM', 'createRoot']);
      }
      if (request === 'react-dom') {
        return callback(null, 'ReactDOM');
      }
      return callback();
    },
    {
      '@wordpress/components': ['wp', 'components'],
      'wp-components': ['wp', 'components'],
      '@wordpress/api-fetch': ['wp', 'apiFetch'],
      'wp-api-fetch': ['wp', 'apiFetch'],
      '@wordpress/i18n': ['wp', 'i18n'],
      'wp-i18n': ['wp', 'i18n'],
      jquery: 'jQuery',
    },
  ],
  resolve: {
    modules: ['node_modules', path.resolve(__dirname, 'node_modules')],
    extensions: ['.js', '.jsx'],
  },
  resolveLoader: {
    modules: ['node_modules', path.resolve(__dirname, 'node_modules')],
  },
  devtool: 'source-map',
};
