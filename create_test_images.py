#!/usr/bin/env python3
"""
Script to create sample Fashion MNIST-like test images for demonstration.
This script generates simple geometric representations of clothing items.
"""

import numpy as np
from PIL import Image, ImageDraw
import os

def create_test_images():
    """Create sample test images that resemble Fashion MNIST items."""
    
    # Create test_images directory
    test_dir = "test_images"
    os.makedirs(test_dir, exist_ok=True)
    
    # Image size
    size = (28, 28)
    
    # Create simple representations of different clothing items
    
    # 1. T-shirt/top
    img = Image.new('L', size, 255)  # White background
    draw = ImageDraw.Draw(img)
    # Simple T-shirt shape
    draw.rectangle([8, 6, 20, 8], fill=0)  # Shoulders
    draw.rectangle([10, 8, 18, 22], fill=0)  # Body
    img.save(os.path.join(test_dir, "sample_tshirt.png"))
    
    # 2. Trouser
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple trouser shape
    draw.rectangle([8, 6, 12, 22], fill=0)  # Left leg
    draw.rectangle([16, 6, 20, 22], fill=0)  # Right leg
    draw.rectangle([8, 6, 20, 10], fill=0)  # Waist
    img.save(os.path.join(test_dir, "sample_trouser.png"))
    
    # 3. Pullover
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple pullover shape (wider than t-shirt)
    draw.rectangle([6, 6, 22, 8], fill=0)  # Shoulders
    draw.rectangle([8, 8, 20, 20], fill=0)  # Body
    draw.rectangle([10, 20, 18, 22], fill=0)  # Bottom hem
    img.save(os.path.join(test_dir, "sample_pullover.png"))
    
    # 4. Dress
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple dress shape (triangular)
    draw.rectangle([10, 6, 18, 10], fill=0)  # Top
    draw.polygon([(8, 10), (20, 10), (22, 22), (6, 22)], fill=0)  # Skirt
    img.save(os.path.join(test_dir, "sample_dress.png"))
    
    # 5. Coat
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple coat shape (long and wide)
    draw.rectangle([6, 6, 22, 8], fill=0)  # Shoulders
    draw.rectangle([7, 8, 21, 24], fill=0)  # Body
    img.save(os.path.join(test_dir, "sample_coat.png"))
    
    # 6. Sandal
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple sandal shape
    draw.ellipse([6, 18, 22, 24], fill=0)  # Sole
    draw.rectangle([12, 14, 16, 18], fill=0)  # Strap
    img.save(os.path.join(test_dir, "sample_sandal.png"))
    
    # 7. Shirt
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple shirt shape (similar to t-shirt but with collar)
    draw.rectangle([10, 5, 18, 7], fill=0)  # Collar
    draw.rectangle([8, 6, 20, 8], fill=0)  # Shoulders
    draw.rectangle([10, 8, 18, 20], fill=0)  # Body
    img.save(os.path.join(test_dir, "sample_shirt.png"))
    
    # 8. Sneaker
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple sneaker shape
    draw.ellipse([6, 16, 22, 24], fill=0)  # Sole
    draw.rectangle([8, 12, 20, 18], fill=0)  # Upper
    draw.line([(8, 14), (20, 14)], fill=255, width=1)  # Detail
    img.save(os.path.join(test_dir, "sample_sneaker.png"))
    
    # 9. Bag
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple bag shape
    draw.rectangle([8, 10, 20, 20], fill=0)  # Body
    draw.arc([8, 6, 20, 14], 0, 180, fill=0, width=2)  # Handle
    img.save(os.path.join(test_dir, "sample_bag.png"))
    
    # 10. Ankle boot
    img = Image.new('L', size, 255)
    draw = ImageDraw.Draw(img)
    # Simple ankle boot shape
    draw.ellipse([6, 18, 22, 24], fill=0)  # Sole
    draw.rectangle([8, 10, 20, 20], fill=0)  # Upper
    img.save(os.path.join(test_dir, "sample_ankle_boot.png"))
    
    print(f"Created 10 sample test images in {test_dir}/")
    
    # List created files
    files = os.listdir(test_dir)
    for i, file in enumerate(sorted(files), 1):
        print(f"{i}. {file}")

if __name__ == "__main__":
    create_test_images()