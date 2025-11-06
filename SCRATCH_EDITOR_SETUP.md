# Scratch Editor Setup Instructions

This document explains how to build and use the local Scratch GUI editor in your Moodle/Iomad installation.

## Overview

The Scratch Editor is integrated into all student dashboards (Elementary, Grade 4-7, High School) via the Quick Actions section. The editor uses the official Scratch GUI from MIT, built locally to ensure it works on your hosted site without external dependencies.

## Directory Structure

```
theme/remui_kids/
├── scratch-gui-develop/     # Source code for Scratch GUI
│   ├── src/                 # React/JSX source files
│   ├── build/              # Built files (created after npm run build)
│   └── package.json        # Dependencies and build scripts
├── scratch_simple.php      # PHP wrapper page for the editor
└── lib/sidebar_helper.php  # Generates URLs for Quick Actions
```

## Building the Scratch Editor

### Prerequisites

- Node.js (v14 or higher)
- npm (comes with Node.js)

### Build Steps

1. **Open Terminal/PowerShell** and navigate to the scratch-gui-develop directory:
   ```bash
   cd C:\wamp64\www\kodeit\iomad\theme\remui_kids\scratch-gui-develop
   ```

2. **Install Dependencies** (only needed once, or after package.json changes):
   ```bash
   npm install
   ```
   This will take 5-10 minutes as it installs all required packages.

3. **Build the Editor**:
   ```bash
   npm run build
   ```
   This compiles the React application into static HTML/JS/CSS files in the `build/` folder.

4. **Verify the Build**:
   After building, you should see a `build/` folder with these files:
   - `index.html` - Main HTML file
   - `static/` - JavaScript, CSS, and asset files
   - Various other supporting files

### Build Output

The build process creates:
```
scratch-gui-develop/build/
├── index.html              # Main entry point
├── static/
│   ├── js/                # Compiled JavaScript
│   ├── css/               # Compiled stylesheets
│   └── media/             # Images, fonts, icons
└── [other files]
```

## How It Works

### 1. URL Generation
In `lib/sidebar_helper.php`, the Scratch Editor URL is defined:
```php
'scratcheditorurl' => (new moodle_url('/theme/remui_kids/scratch_simple.php'))->out()
```

### 2. PHP Wrapper
`scratch_simple.php` serves as a wrapper that:
- Checks user authentication (`require_login()`)
- Loads the local Scratch build via iframe
- Provides a branded header with save/share buttons
- Uses absolute URLs for production compatibility

### 3. Iframe Embedding
The page embeds the local Scratch build:
```php
$scratch_editor_url = $wwwroot . '/theme/remui_kids/scratch-gui-develop/build/index.html';
```

## Integration Points

The Scratch Editor is accessible from these locations:

### Elementary Dashboard (Grades 1-3)
- **File**: `templates/dashboard/elementary_sidebar.mustache`
- **Section**: Quick Actions
- **Card**: "Scratch Editor" with puzzle piece icon

### Grade 4-7 Dashboard
- **File**: `grade4-7/components/g4g7_sidebar.php`
- **Section**: Quick Actions
- **Card**: "Scratch Editor"

### High School Dashboard
- **File**: (similar integration)
- **Section**: Quick Actions
- **Card**: "Scratch Editor"

## Features

### For Students:
- ✅ **Full Block-Based Coding** - All Scratch 3.0 blocks available
- ✅ **Sprite Editor** - Draw and edit sprites
- ✅ **Sound Editor** - Record and edit sounds
- ✅ **Costume Editor** - Create animations
- ✅ **Extensions** - Music, Pen, Video Sensing, Text-to-Speech, etc.
- ✅ **Save Projects** - Download as .sb3 files
- ✅ **Load Projects** - Upload existing Scratch projects
- ✅ **Offline Capable** - Works without internet after initial load

### For Teachers:
- ✅ **No External Dependencies** - Runs entirely on your server
- ✅ **Privacy** - Student projects stay local
- ✅ **Custom Branding** - Purple header with school name
- ✅ **Progress Tracking** - Students can save and share their work

## Troubleshooting

### Build fails with errors:
1. Make sure Node.js is installed: `node --version`
2. Clear old builds: `npm run clean`
3. Delete node_modules and reinstall: 
   ```bash
   rm -rf node_modules package-lock.json
   npm install
   ```

### Editor doesn't load (404 error):
1. Verify build exists: Check `scratch-gui-develop/build/index.html`
2. Check permissions: Ensure web server can read the build folder
3. Clear browser cache
4. Check $CFG->wwwroot in config.php matches your domain

### Blank page or loading spinner:
1. Open browser DevTools (F12) and check Console for errors
2. Verify all static assets loaded (check Network tab)
3. Check iframe sandbox permissions in scratch_simple.php

### "Invalid embed" or CORS errors:
- This should NOT happen with local build
- If you see this, verify you're using the local build URL, not an external one

## Development Mode

For development/testing, you can run the Scratch GUI in dev mode:

```bash
cd scratch-gui-develop
npm start
```

This starts a development server at `http://localhost:8601` with hot-reloading.

## Updates and Maintenance

### Updating Scratch GUI:
1. Pull latest changes from GitHub (if desired)
2. Run `npm install` to update dependencies
3. Run `npm run build` to rebuild

### File Size:
- Source: ~50MB (with node_modules)
- Build: ~5-10MB (optimized production files)
- Build is what gets served to users

## Security

### Iframe Sandbox:
The editor runs in a sandboxed iframe with restricted permissions:
```html
sandbox="allow-same-origin allow-scripts allow-forms allow-modals 
         allow-popups allow-popups-to-escape-sandbox allow-downloads"
```

### Access Control:
- Requires Moodle authentication (`require_login()`)
- Only logged-in students can access
- No external API calls or data submission

## Performance

### Loading Time:
- First load: 2-5 seconds (downloads ~3MB)
- Subsequent loads: <1 second (cached)

### Browser Compatibility:
- Chrome/Edge: ✅ Full support
- Firefox: ✅ Full support
- Safari: ✅ Full support
- Mobile browsers: ⚠️ Limited (touch controls may vary)

## License

Scratch GUI is licensed under AGPL-3.0 by MIT.
See `scratch-gui-develop/LICENSE` for full details.

## Support

For issues specific to:
- **Scratch GUI bugs**: Report to https://github.com/scratchfoundation/scratch-gui
- **Integration issues**: Check this documentation
- **Moodle/Iomad issues**: Consult Moodle forums

---

Last Updated: October 2025
Version: Scratch GUI 5.2.3

